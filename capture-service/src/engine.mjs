// The capture engine: discover -> capture -> localise -> rewrite -> verify -> package.
// `runJob(job, {dir, checkpoint, isCancelled, validate})` is the only public entry point.
import { load } from 'cheerio';
import robotsParser from 'robots-parser';
import fs from 'node:fs/promises';
import { createReadStream, createWriteStream } from 'node:fs';
import { Readable } from 'node:stream';
import path from 'node:path';
import http from 'node:http';
import JSZip from 'jszip';
import { PNG } from 'pngjs';
import pixelmatch from 'pixelmatch';
import mime from './mime.mjs';
import { safeFetch, normalize, policy, inScope, unsafeRoute, tracking, USER_AGENT, ROBOTS_AGENT, pageKey, sameSite } from './security.mjs';
import { Assets } from './assets.mjs';
import { outputPath, hash, inside } from './paths.mjs';
import { launchBrowser, restartBrowser, isBrowserCrashError } from './browser.mjs';
import { RUNTIME_JS } from './runtime.mjs';
import { captureDesignTruth } from './figma/truth.mjs';
import { compileFigmaArtifacts } from './figma/compiler.mjs';
import { chooseCanonicalSnapshot } from './snapshot-selection.mjs';
import { fileURLToPath } from 'node:url';

const PROJECT_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');

export const viewports = { desktop: { width: 1440, height: 900 }, tablet: { width: 768, height: 1024 }, mobile: { width: 390, height: 844 } };
export const STAGES = ['queued', 'discovering', 'review', 'capturing', 'downloading', 'rewriting', 'validating', 'building'];

/** Thrown for cancellation / runtime limit. Never swallowed by per-page error handling. */
export class StopError extends Error {}

const SEVERITY = { page: 'error', job: 'error', restriction: 'warning', asset: 'warning', visual: 'warning', content: 'warning', media: 'warning', layout: 'warning', remote: 'warning', verification: 'warning', css: 'warning', interaction: 'info', link: 'info', script: 'info', seo: 'info', form: 'info', console: 'info', request: 'info', discovery: 'info' };
const STATIC_FILE = /\.(?:css|m?js|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|mp4|webm|mp3|json|map)$/i;
const COMPRESSED = /\.(?:png|jpe?g|gif|webp|avif|ico|woff2?|zip|gz|br|mp4|webm|mp3|ogg|m4a)$/i;
const sleep = ms => new Promise(r => setTimeout(r, ms));
const isStop = e => e instanceof StopError || /Job cancelled|runtime limit/i.test(e?.message || '');
const TRANSIENT_NETWORK = /(?:timed out|timeout|ECONNRESET|ECONNREFUSED|EAI_AGAIN|socket hang up|connection reset|ERR_(?:TIMED_OUT|CONNECTION_RESET|CONNECTION_CLOSED|HTTP2_PROTOCOL_ERROR|NETWORK_CHANGED)|temporarily unavailable|502|503|504)/i;



/** A readable that opens its file only when the ZIP writer reaches it (avoids fd exhaustion). */
function lazyFile(file) {
  let inner;
  return new Readable({
    read() {
      if (inner) return void inner.resume();
      inner = createReadStream(file);
      inner.on('data', c => { if (!this.push(c)) inner.pause(); });
      inner.on('end', () => this.push(null));
      inner.on('error', e => this.destroy(e));
    },
  });
}

export async function runJob(job, { dir, checkpoint = () => {}, isCancelled = () => false, validate = policy } = {}) {
  const deadline = Date.now() + job.settings.maxMinutes * 60000;
  const typeCounts = new Map();
  let browser, deadlineTimer;

  const issue = (type, message, url, severity) => {
    const sev = severity || SEVERITY[type] || 'warning';
    const text = String(message).slice(0, 500);
    if (job.issues.length >= 2000) return;
    const n = typeCounts.get(type) || 0;
    if (n >= 300 && sev === 'info') return; // stop console/request floods
    if (job.issues.some(i => i.type === type && i.message === text && i.url === url)) return;
    typeCounts.set(type, n + 1);
    job.issues.push({ type, severity: sev, message: text, url });
  };
  const check = () => {
    if (isCancelled()) throw new StopError('Job cancelled.');
    if (Date.now() > deadline) throw new StopError('Runtime limit reached. Retry resumes from saved checkpoints.');
  };
  const update = async (stage, activity, progress) => {
    check();
    job.stage = stage;
    job.activity = activity;
    if (progress !== undefined) job.progress = progress;
    await checkpoint(job);
  };

  for (const sub of ['export', 'screenshots', 'pages']) await fs.mkdir(path.join(/*turbopackIgnore: true*/ dir, sub), { recursive: true });
  for (const i of job.issues) typeCounts.set(i.type, (typeCounts.get(i.type) || 0) + 1);

  // ---- network plumbing -------------------------------------------------------------
  let requestCount = 0, networkBytes = 0, activeRequests = 0;
  let assets;
  const waiters = [];
  async function fetchResource(url, headers = {}) {
    check();
    if (++requestCount > 9000) throw new StopError('Network request limit (9,000) reached. Retry resumes from saved checkpoints.');
    if (tracking.test(url)) throw new Error('Tracking resource blocked.');
    const u = new URL(url);
    // Action-looking routes (logout, add-to-cart, ...) are blocked, but static files such as
    // /cart.min.js or /account.css are harmless and needed for a faithful snapshot.
    if (!STATIC_FILE.test(u.pathname) && unsafeRoute.test(u.pathname + u.search)) throw new Error('Unsafe action URL blocked.');

    // Reuse first-party assets across desktop/tablet/mobile instead of downloading identical
    // Next/Vite bundles and fonts three times. Range requests are never served from this cache.
    if (!headers.range) {
      const cached = await assets?.cached(url);
      if (cached) return cached;
    }

    const media = /\.(?:mp4|webm|mov|m4v|mp3|ogg|m4a)(?:$|[?#])/i.test(url);
    const perRequest = Math.min(job.settings.maxBytes, media ? 64 * 1024 * 1024 : 24 * 1024 * 1024);
    let result, lastError;
    for (let attempt = 0; attempt < 3; attempt++) {
      try {
        result = await safeFetch(url, { validate, maxBytes: perRequest, timeout: attempt ? 40000 : 25000, headers });
        break;
      } catch (e) {
        lastError = e;
        if (!TRANSIENT_NETWORK.test(e.message) || attempt === 2) throw e;
        await sleep(250 * (attempt + 1));
      }
    }
    if (!result) throw lastError || new Error('Request failed.');
    networkBytes += result.body.length;
    if (networkBytes > job.settings.maxBytes * 4) throw new StopError('Network transfer budget reached. Increase the asset budget and retry.');
    return result;
  }
  async function limitedFetch(url, headers) {
    if (activeRequests >= 8) await new Promise(resolve => waiters.push(resolve));
    activeRequests++;
    try {
      return await fetchResource(url, headers);
    } finally {
      activeRequests--;
      waiters.shift()?.();
    }
  }

  assets = new Assets(job, dir, validate, issue, check);

  // ---- robots.txt (RFC 9309: 4xx = no rules, 5xx/unreachable = disallow) ---------------
  const robots = new Map();
  async function robotsFor(url) {
    const origin = new URL(url).origin;
    if (!robots.has(origin)) {
      let rules;
      try {
        const res = await safeFetch(origin + '/robots.txt', { validate, maxBytes: 512000, timeout: 15000 });
        if (res.status >= 500) {
          rules = 'deny';
          issue('restriction', `robots.txt answered HTTP ${res.status}. The robots standard treats this as "do not crawl"; try again later.`, origin, 'error');
        } else rules = robotsParser(origin + '/robots.txt', res.status >= 200 && res.status < 300 ? res.body.toString() : '');
      } catch (e) {
        if (isStop(e) || isBrowserCrashError(e)) throw e;
        rules = 'deny';
        issue('restriction', `robots.txt could not be reached (${e.message}); the host is treated as unavailable.`, origin, 'error');
      }
      robots.set(origin, rules);
    }
    return robots.get(origin);
  }
  async function allowed(url) {
    const rules = await robotsFor(url);
    return rules !== 'deny' && rules.isAllowed(url, ROBOTS_AGENT) !== false;
  }

  // ---- browser contexts --------------------------------------------------------------
  let root = job.root || job.url;
  const navRedirects = new Map();
  /** page.goto that follows redirects through the validated network path. */
  async function gotoSafe(p, url, options) {
    let target = url;
    for (let hop = 0; hop < 5; hop++) {
      for (let attempt = 0; attempt < 3; attempt++) {
        try {
          return await p.goto(target, options);
        } catch (e) {
          if (isStop(e) || isBrowserCrashError(e)) throw e;
          const next = navRedirects.get(target);
          if (next && next !== target) {
            if (!inScope(next, root, navScope)) throw new Error(`Redirects outside the site (${new URL(next).host}).`);
            target = next;
            break;
          }
          if (!TRANSIENT_NETWORK.test(e?.message || '') || attempt === 2) throw e;
          issue('request', `Transient navigation failure; retrying automatically (${attempt + 1}/2): ${String(e.message).split('\n')[0]}`, target, 'info');
          await sleep(450 * (attempt + 1));
        }
      }
    }
    throw new Error('Too many redirects.');
  }
  const navScope = { subdomains: job.settings.subdomains };
  async function context(name) {
    const vp = job.settings.dimensions?.[name] || viewports[name] || viewports.desktop;
    const ctx = await browser.newContext({
      viewport: vp, deviceScaleFactor: 1, serviceWorkers: 'block', acceptDownloads: false, bypassCSP: true,
      userAgent: USER_AGENT, locale: 'en-US', isMobile: name === 'mobile', hasTouch: name === 'mobile' || name === 'tablet',
    });
    ctx.setDefaultTimeout(15000);
    await ctx.routeWebSocket('**/*', ws => ws.close());
    await ctx.route('**/*', async route => {
      const r = route.request();
      try {
        check();
        const url = r.url();
        if (!/^https?:/i.test(url)) return void (await route.abort());
        if (r.method() !== 'GET') throw new Error('Non-GET request blocked (forms, analytics and APIs are not called during capture).');
        if (r.isNavigationRequest()) {
          let mainFrame = false;
          try { mainFrame = r.frame() === r.frame().page().mainFrame(); } catch { /* worker request */ }
          if (!mainFrame) throw new Error('Embedded frame blocked.');
          if (!inScope(url, root, navScope)) throw new Error('Navigation outside the capture scope was blocked.');
          if (!(await allowed(url))) throw new Error('Navigation blocked by robots.txt.');
        }
        const response = await limitedFetch(url, { accept: r.headers().accept, 'accept-language': r.headers()['accept-language'], range: r.headers().range, referer: r.headers().referer });
        if (!r.isNavigationRequest()) {
          try {
            await assets.remember(url, response);
          } catch (e) {
            // HTTP errors are reported once, when the rewriter tries to localise the reference.
            if (!/^HTTP \d+/.test(e.message)) issue('asset', e.message, url);
          }
        }
        if (response.url !== url && r.isNavigationRequest()) {
          // Never hand Chromium a 3xx: it follows redirects itself, outside this route handler,
          // which would bypass the network policy (v1 SSRF gap). Abort and let gotoSafe()
          // navigate to the already-validated final URL instead.
          navRedirects.set(url, response.url);
          return void (await route.abort('aborted'));
        }
        // Sub-resources: serve the (validated) final body directly under the requested URL.
        const headers = { ...response.headers };
        for (const key of ['content-encoding', 'transfer-encoding', 'content-length', 'set-cookie', 'content-security-policy', 'content-security-policy-report-only', 'x-frame-options', 'strict-transport-security']) delete headers[key];
        headers['access-control-allow-origin'] = '*';
        await route.fulfill({ status: response.status, headers, body: response.body });
      } catch (e) {
        if (!isStop(e)) issue('request', e.message, r.url(), /blocked/i.test(e.message) ? 'info' : 'warning');
        await route.abort().catch(() => {});
      }
    });
    ctx.on('page', p => { if (ctx.pages().length > 1) p.close().catch(() => {}); });
    return ctx;
  }

  async function ready(p) {
    await p.waitForLoadState('load', { timeout: 12000 }).catch(() => {});

    // Encourage native/page-builder lazy resources to resolve before we snapshot the DOM.
    // We only copy common lazy attributes when the real resource has not loaded yet.
    await p.evaluate(() => {
      // Remember reveal intent before scrolling triggers the source library and removes its
      // hidden marker. The local export can then replay the reveal instead of only preserving
      // the already-finished end state.
      document.querySelectorAll('[data-aos]').forEach(el => el.setAttribute('data-sitemirror-reveal', 'aos'));
      document.querySelectorAll('.elementor-invisible').forEach(el => el.setAttribute('data-sitemirror-reveal', 'elementor'));
      document.querySelectorAll('img').forEach(img => {
        img.loading = 'eager';
        const lazy = img.getAttribute('data-src') || img.getAttribute('data-lazy-src') || img.getAttribute('data-original');
        if (lazy && (!img.getAttribute('src') || !img.complete || img.naturalWidth === 0)) img.setAttribute('src', lazy);
        const set = img.getAttribute('data-srcset') || img.getAttribute('data-lazy-srcset');
        if (set && !img.getAttribute('srcset')) img.setAttribute('srcset', set);
      });
      document.querySelectorAll('source').forEach(source => {
        const picture = source.parentElement?.tagName === 'PICTURE';
        const set = source.getAttribute('data-srcset') || source.getAttribute('data-lazy-srcset');
        if (set && picture && !source.getAttribute('srcset')) source.setAttribute('srcset', set);
        const lazy = source.getAttribute('data-src') || source.getAttribute('data-lazy-src') || source.getAttribute('data-original');
        if (lazy) {
          // <picture><source> consumes srcset; <video>/<audio><source> consumes src.
          // Treating every lazy <source> as an image can make hero video disappear.
          if (picture && !source.getAttribute('srcset')) source.setAttribute('srcset', lazy);
          else if (!picture && !source.getAttribute('src')) source.setAttribute('src', lazy);
        }
      });
      document.querySelectorAll('video,audio').forEach(media => {
        media.preload = 'auto';
        if (media instanceof HTMLVideoElement) {
          if (media.muted) media.setAttribute('muted', '');
          if (media.autoplay) media.setAttribute('autoplay', '');
          if (media.loop) media.setAttribute('loop', '');
          if (media.playsInline) media.setAttribute('playsinline', '');
          if (media.poster && !media.getAttribute('poster')) media.setAttribute('poster', media.poster);
        }
        const lazy = media.getAttribute('data-src') || media.getAttribute('data-video-src');
        if (lazy && !media.getAttribute('src')) media.setAttribute('src', lazy);
        const poster = media.getAttribute('data-poster') || media.getAttribute('data-video-poster');
        if (media instanceof HTMLVideoElement && poster && !media.getAttribute('poster')) media.setAttribute('poster', poster);
        try { media.load(); } catch {}
      });
      document.querySelectorAll('[data-bg],[data-background],[data-background-image],[data-bg-src]').forEach(el => {
        const raw = el.getAttribute('data-bg') || el.getAttribute('data-background') || el.getAttribute('data-background-image') || el.getAttribute('data-bg-src');
        if (raw && !/background(?:-image)?\s*:/i.test(el.getAttribute('style') || '')) {
          const clean = raw.replace(/^url\((['"]?)(.*)\1\)$/i, '$2');
          el.style.backgroundImage = `url("${clean.replace(/"/g, '%22')}")`;
        }
      });
    }).catch(() => {});

    await p.evaluate(async () => {
      if (document.fonts?.ready) await Promise.race([document.fonts.ready, new Promise(r => setTimeout(r, 3000))]);
    }).catch(() => {});

    // Scroll the full page, not just a fixed number of viewport heights. This triggers
    // IntersectionObserver animations, lazy images and late page-builder sections. The loop
    // stops once the bottom/height remains stable, with a hard cap for infinite-scroll pages.
    let stableBottom = 0;
    for (let i = 0; i < 80; i++) {
      check();
      const state = await p.evaluate(() => {
        const el = document.scrollingElement || document.documentElement;
        const before = el.scrollTop;
        const height = Math.max(document.body?.scrollHeight || 0, document.documentElement.scrollHeight);
        const step = Math.max(320, Math.floor(innerHeight * 0.78));
        scrollTo(0, Math.min(before + step, Math.max(0, height - innerHeight)));
        const atBottom = Math.ceil(scrollY + innerHeight) >= height - 3;
        return { y: scrollY, height, atBottom };
      }).catch(() => ({ y: 0, height: 0, atBottom: true }));
      // IntersectionObserver callbacks only need a short event-loop opportunity at each stop;
      // image completion is handled separately below. This keeps long-page capture materially
      // faster without skipping reveal/lazy-load triggers.
      await sleep(i < 4 ? 120 : 70);
      if (state.atBottom) {
        stableBottom++;
        await sleep(180);
        const changed = await p.evaluate(previous => Math.max(document.body?.scrollHeight || 0, document.documentElement.scrollHeight) > previous + 8, state.height).catch(() => false);
        if (!changed && stableBottom >= 2) break;
        if (changed) stableBottom = 0;
      }
    }

    await p.waitForLoadState('networkidle', { timeout: 3500 }).catch(() => {});
    await p.evaluate(async () => {
      const pending = [...document.images].filter(img => !img.complete).slice(0, 120);
      await Promise.race([Promise.all(pending.map(img => new Promise(resolve => {
        const done = () => resolve();
        img.addEventListener('load', done, { once: true });
        img.addEventListener('error', done, { once: true });
      }))), new Promise(r => setTimeout(r, 5000))]);
      // Materialise common reveal-library end states. These classes are normally added only
      // after IntersectionObserver/JS fires and otherwise disappear when source JS is removed.
      document.querySelectorAll('[data-aos]').forEach(el => {
        el.setAttribute('data-sitemirror-reveal', el.getAttribute('data-sitemirror-reveal') || 'aos');
        el.classList.add('aos-animate');
      });
      document.querySelectorAll('.elementor-invisible').forEach(el => {
        el.setAttribute('data-sitemirror-reveal', el.getAttribute('data-sitemirror-reveal') || 'elementor');
        el.classList.remove('elementor-invisible');
      });
      scrollTo(0, 0);
      await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));
    }).catch(() => {});

    // Framer Motion / GSAP / React hydration often updates inline styles for several hundred
    // milliseconds after load. The old 320 ms pause captured heroes mid-transition.
    await sleep(Math.max(250, Number(job.settings.settleMs || 900)));
    await p.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)))).catch(() => {});

    // Do NOT inject global animation/transition disabling CSS into the document here.
    // p.screenshot({animations:'disabled'}) freezes screenshots without poisoning the HTML
    // we save for the exported clone.
  }
  // Video/canvas pixels change every frame and made healthy captures look 6–10% different.
  // Mask them for pixel diff, while media structure/bounds are verified separately below.
  const screenshot = (p, name) => p.screenshot({
    path: path.join(dir, 'screenshots', name), animations: 'disabled', timeout: 25000,
    mask: [p.locator('video:visible'), p.locator('canvas:visible')],
  });

  // Add portable interaction/motion metadata while the source application is still alive.
  // This does not change layout. It gives the exported local runtime enough information to
  // recover hero sliders, swipe controls and scroll-reveal behavior when framework hydration
  // is intentionally removed from the clean clone.
  async function annotateDynamicStructures(p) {
    return p.evaluate(() => {
      const seen = new Set();
      let sliders = 0, autoplay = 0, reveals = 0, hoverMenus = 0;
      const visible = el => {
        const r = el.getBoundingClientRect();
        const s = getComputedStyle(el);
        return r.width > 2 && r.height > 2 && s.display !== 'none' && s.visibility !== 'hidden' && Number(s.opacity || 1) > 0.01;
      };
      const activeLike = el => /(?:^|\s)(?:active|is-active|current|swiper-slide-active|slick-current|selected)(?:\s|$)/i.test(el.className || '') || el.getAttribute('aria-current') === 'true' || el.getAttribute('aria-hidden') === 'false';
      const intervalFor = host => {
        for (const name of ['data-sitemirror-interval','data-bs-interval','data-interval','data-autoplay-speed','data-speed']) {
          const n = Number(host.getAttribute(name));
          if (Number.isFinite(n) && n >= 1000 && n <= 20000) return Math.round(n);
        }
        return 5000;
      };
      const register = (host, selector, library, controlSelectors = {}) => {
        if (!(host instanceof Element) || seen.has(host)) return;
        let slides = [...host.querySelectorAll(selector)].filter(el => !el.classList.contains('slick-cloned'));
        if (slides.length < 2 || slides.length > 80) return;
        seen.add(host);
        const rects = slides.map(el => ({ el, rect: el.getBoundingClientRect(), on: visible(el) }));
        const visibleRows = rects.filter(x => x.on && x.rect.bottom > 0 && x.rect.top < innerHeight);
        let activeIndex = slides.findIndex(activeLike);
        if (activeIndex < 0 && visibleRows.length) {
          const cx = innerWidth / 2, cy = innerHeight / 2;
          activeIndex = slides.indexOf(visibleRows.sort((a,b) => {
            const da = Math.abs((a.rect.left + a.rect.right) / 2 - cx) + Math.abs((a.rect.top + a.rect.bottom) / 2 - cy);
            const db = Math.abs((b.rect.left + b.rect.right) / 2 - cx) + Math.abs((b.rect.top + b.rect.bottom) / 2 - cy);
            return da - db;
          })[0].el);
        }
        if (activeIndex < 0) activeIndex = 0;
        let id = host.id;
        if (!id || !/^[A-Za-z0-9_-]+$/.test(id)) {
          id = `sitemirror-live-slider-${sliders + 1}`;
          host.id = id;
        }
        host.setAttribute('data-sitemirror-slider', 'true');
        host.setAttribute('data-sitemirror-library', library || 'generic');
        host.setAttribute('data-sitemirror-active-index', String(activeIndex));
        const hostRect = host.getBoundingClientRect();
        const overlapping = rects.filter(x => x.on && x.rect.width > 16 && x.rect.height > 16 && x.rect.left < hostRect.right && x.rect.right > hostRect.left).length;
        const single = overlapping <= 1 || visibleRows.length <= 1;
        host.setAttribute('data-sitemirror-layout', single ? 'single' : 'multi');
        const explicitOff = /^(?:false|0|no|off)$/i.test(host.getAttribute('data-autoplay') || host.getAttribute('data-sitemirror-autoplay') || '');
        const explicitOn = /^(?:true|1|yes|on|carousel|autoplay)$/i.test(host.getAttribute('data-autoplay') || host.getAttribute('data-bs-ride') || host.getAttribute('data-ride') || '');
        const heroLike = single && hostRect.top < Math.max(1200, innerHeight * 1.4) && ['bootstrap','swiper','slick','owl','splide','flickity'].includes(library);
        if (!explicitOff && (explicitOn || heroLike)) {
          host.setAttribute('data-sitemirror-autoplay', 'true');
          host.setAttribute('data-sitemirror-interval', String(intervalFor(host)));
          autoplay++;
        }
        slides.forEach((slide, index) => {
          slide.setAttribute('data-slide', 'true');
          slide.setAttribute('data-sitemirror-slide-index', String(index));
          if (index === activeIndex) slide.setAttribute('data-sitemirror-capture-active', 'true');
          else slide.removeAttribute('data-sitemirror-capture-active');
        });
        const scope = host.parentElement || host;
        const markControl = (sel, attr) => {
          const all = [...host.querySelectorAll(sel), ...scope.querySelectorAll(`:scope > ${sel}`)];
          for (const c of [...new Set(all)]) {
            c.setAttribute(attr, 'true');
            c.setAttribute('aria-controls', id);
            if (!c.getAttribute('role') && c.tagName !== 'BUTTON') c.setAttribute('role', 'button');
          }
        };
        if (controlSelectors.prev) markControl(controlSelectors.prev, 'data-prev');
        if (controlSelectors.next) markControl(controlSelectors.next, 'data-next');
        sliders++;
      };
      const defs = [
        ['.carousel', '.carousel-item', 'bootstrap', '.carousel-control-prev', '.carousel-control-next'],
        ['.swiper,.swiper-container', '.swiper-slide', 'swiper', '.swiper-button-prev', '.swiper-button-next'],
        ['.slick-slider', '.slick-slide', 'slick', '.slick-prev', '.slick-next'],
        ['.owl-carousel', '.owl-item', 'owl', '.owl-prev', '.owl-next'],
        ['.splide', '.splide__slide', 'splide', '.splide__arrow--prev', '.splide__arrow--next'],
        ['.flickity-enabled', '.carousel-cell,.flickity-slider > *', 'flickity', '.previous', '.next'],
      ];
      for (const [container, slide, library, prev, next] of defs) for (const host of document.querySelectorAll(container)) register(host, slide, library, { prev, next });
      // Custom hero/marketing sliders frequently use no public library class at all.
      for (const host of document.querySelectorAll('[data-slider],[data-carousel],[class*="hero-slider" i],[class*="hero-carousel" i],[class*="slideshow" i]')) {
        register(host, ':scope > .slide,:scope > [class*="slide" i],:scope > [data-slide]', 'generic', {
          prev:'[data-prev],[class*="prev" i],[aria-label*="previous" i]',
          next:'[data-next],[class*="next" i],[aria-label*="next" i]'
        });
      }
      for (const el of document.querySelectorAll('[data-aos],[data-sitemirror-reveal],[data-animation],[data-animate]')) {
        if (!el.hasAttribute('data-sitemirror-reveal')) el.setAttribute('data-sitemirror-reveal', el.hasAttribute('data-aos') ? 'aos' : 'generic');
        reveals++;
      }
      // Hover/mega menus often depend on app JavaScript even though their submenu HTML is
      // already present. Record the relationship so the local runtime can recover it only when
      // the source behavior does not respond.
      for (const item of document.querySelectorAll('nav li,header li,[role="navigation"] li,.menu-item')) {
        const submenu = item.querySelector(':scope > .sub-menu,:scope > .dropdown-menu,:scope > .mega-menu,:scope > [role="menu"]');
        const trigger = item.querySelector(':scope > a,:scope > button,:scope > [role="button"]');
        if (!submenu || !trigger) continue;
        let id = submenu.id;
        if (!id || !/^[A-Za-z0-9_-]+$/.test(id)) { id = `sitemirror-hover-menu-${hoverMenus + 1}`; submenu.id = id; }
        item.setAttribute('data-sitemirror-hover-control', 'true');
        trigger.setAttribute('aria-controls', id);
        trigger.setAttribute('aria-haspopup', trigger.getAttribute('aria-haspopup') || 'menu');
        hoverMenus++;
        if (hoverMenus >= 60) break;
      }
      return { sliders, autoplay, reveals, hoverMenus };
    }).catch(() => ({ sliders: 0, autoplay: 0, reveals: 0, hoverMenus: 0 }));
  }

  async function materializeOpenShadowRoots(p) {
    return p.evaluate(() => {
      let count = 0;
      for (const host of document.querySelectorAll('*')) {
        const root = host.shadowRoot;
        if (!root || host.querySelector(':scope > template[data-sitemirror-shadowroot]')) continue;
        const template = document.createElement('template');
        template.setAttribute('shadowrootmode', 'open');
        template.setAttribute('data-sitemirror-shadowroot', 'true');
        template.innerHTML = root.innerHTML;
        host.prepend(template);
        count++;
      }
      return count;
    }).catch(() => 0);
  }

  async function rasterizeSafeCanvases(p) {
    if (job.settings.scripts === 'preserve') return 0;
    const canvases = p.locator('canvas:visible');
    const total = Math.min(await canvases.count().catch(() => 0), 8);
    let replaced = 0;
    for (let i = total - 1; i >= 0; i--) {
      try {
        const canvas = canvases.nth(i);
        const box = await canvas.boundingBox();
        if (!box || box.width < 8 || box.height < 8 || box.width * box.height > 4_000_000) continue;
        const png = await canvas.screenshot({ animations: 'disabled', timeout: 5000 });
        if (!png?.length || png.length > 2 * 1024 * 1024) continue;
        const src = `data:image/png;base64,${png.toString('base64')}`;
        await canvas.evaluate((el, data) => {
          const img = document.createElement('img');
          img.src = data;
          img.setAttribute('data-sitemirror-canvas-snapshot', 'true');
          for (const attr of [...el.attributes]) if (!['width','height'].includes(attr.name)) img.setAttribute(attr.name, attr.value);
          const r = el.getBoundingClientRect();
          if (!img.getAttribute('width') && r.width) img.setAttribute('width', String(Math.round(r.width)));
          if (!img.getAttribute('height') && r.height) img.setAttribute('height', String(Math.round(r.height)));
          el.replaceWith(img);
        }, src);
        replaced++;
      } catch { /* a tainted/WebGL canvas can still fail element capture */ }
    }
    return replaced;
  }

  async function pageMetrics(p) {
    return p.evaluate(() => {
      const visible = el => {
        const r = el.getBoundingClientRect();
        const s = getComputedStyle(el);
        return r.width > 2 && r.height > 2 && s.display !== 'none' && s.visibility !== 'hidden';
      };
      const count = selector => [...document.querySelectorAll(selector)].filter(visible).length;
      const sections = [...document.querySelectorAll('main section, main > div, body > section')].filter(visible);
      const heroEl = sections.find(el => {
        const r = el.getBoundingClientRect();
        return r.top < innerHeight * 0.85 && r.height > Math.min(220, innerHeight * 0.25);
      }) || document.querySelector('main') || document.body;
      const heroRect = heroEl?.getBoundingClientRect?.();
      const heroCount = selector => heroEl ? [...heroEl.querySelectorAll(selector)].filter(visible).length : 0;
      const bg = heroEl ? getComputedStyle(heroEl).backgroundImage : 'none';
      return {
        documentHeight: Math.max(document.body?.scrollHeight || 0, document.documentElement.scrollHeight),
        textLength: (document.body?.innerText || '').replace(/\s+/g, ' ').trim().length,
        images: count('img,picture'), videos: count('video'), canvases: count('canvas'), svgs: count('svg'), sections: sections.length,
        links: count('a[href]'), buttons: count('button,[role="button"]'), forms: count('form'), navigation: count('nav,[role="navigation"]'),
        sliders: count('[data-sitemirror-slider="true"],.swiper,.slick-slider,.owl-carousel,.splide,.carousel'),
        reveals: count('[data-sitemirror-reveal],[data-aos]'),
        hero: {
          height: Math.round(heroRect?.height || 0),
          textLength: (heroEl?.innerText || '').replace(/\s+/g, ' ').trim().length,
          images: heroCount('img,picture'), videos: heroCount('video'), canvases: heroCount('canvas'), svgs: heroCount('svg'),
          background: !!bg && bg !== 'none',
        },
      };
    }).catch(() => null);
  }

  function compareMetrics(source, exported, pageUrl, viewport) {
    if (!source || !exported) return;
    if (source.videos > exported.videos) issue('media', `${source.videos - exported.videos} video element${source.videos - exported.videos === 1 ? '' : 's'} missing from the export at ${viewport}.`, pageUrl);
    if (source.canvases > exported.canvases && job.settings.scripts !== 'safe') issue('media', `${source.canvases - exported.canvases} canvas/WebGL surface${source.canvases - exported.canvases === 1 ? '' : 's'} missing from the export at ${viewport}.`, pageUrl);
    if (source.images >= 4 && exported.images < source.images * 0.8) issue('media', `Image/picture coverage fell from ${source.images} to ${exported.images} at ${viewport}.`, pageUrl);
    if (source.documentHeight > 800 && exported.documentHeight < source.documentHeight * 0.78) issue('content', `Exported page height is ${Math.round((exported.documentHeight / source.documentHeight) * 100)}% of the source at ${viewport}; a late-rendered section may be missing.`, pageUrl);
    const sourceControls = Number(source.links || 0) + Number(source.buttons || 0);
    const exportControls = Number(exported.links || 0) + Number(exported.buttons || 0);
    if (sourceControls >= 8 && exportControls < sourceControls * 0.8) issue('interaction', `Interactive control coverage fell from ${sourceControls} to ${exportControls} at ${viewport}; responsive navigation or a widget may be missing.`, pageUrl, 'warning');
    if (Number(source.sliders || 0) > Number(exported.sliders || 0)) issue('interaction', `A slider/carousel structure is missing from the export at ${viewport}.`, pageUrl, 'warning');
    const sm = (source.hero.videos || 0) + (source.hero.canvases || 0) + (source.hero.images || 0) + (source.hero.background ? 1 : 0);
    const em = (exported.hero.videos || 0) + (exported.hero.canvases || 0) + (exported.hero.images || 0) + (exported.hero.background ? 1 : 0);
    if (sm > 0 && em < sm) issue('media', `Hero media coverage is lower in the export at ${viewport} (${em}/${sm}).`, pageUrl);
  }

  // Discovery is intentionally lighter than full capture, but it still scrolls enough to
  // trigger JavaScript-rendered footer/navigation links that appear only after intersection.
  async function readyForDiscovery(p) {
    await p.waitForLoadState('load', { timeout: 6000 }).catch(() => {});
    for (let i = 0; i < 18; i++) {
      check();
      const atBottom = await p.evaluate(() => {
        const height = Math.max(document.body?.scrollHeight || 0, document.documentElement.scrollHeight);
        scrollBy(0, Math.max(520, Math.floor(innerHeight * 1.45)));
        return Math.ceil(scrollY + innerHeight) >= height - 3;
      }).catch(() => true);
      await sleep(90);
      if (atBottom) break;
    }
    await p.evaluate(() => scrollTo(0, 0)).catch(() => {});
    await sleep(150);
  }

  const filters = { ...job.settings, subdomains: job.settings.subdomains };
  const wanted = url => inScope(url, root, filters);

  try {
    ({ browser } = await launchBrowser().then(r => {
      job.browser = r.info;
      return r;
    }));
    deadlineTimer = setTimeout(() => {
      restartBrowser('capture runtime deadline').catch(() => {});
    }, Math.max(1, deadline - Date.now()));

    // ================================ DISCOVERY ================================
    if (job.task === 'discover') {
      if (!job.root) {
        await update('discovering', 'Checking the website address', null);
        try {
          const res = await safeFetch(job.url, { validate, maxBytes: 5 * 1024 * 1024, headers: { accept: 'text/html,application/xhtml+xml,*/*;q=0.8' } });
          job.root = normalize(res.url);
          if (job.root !== job.url) issue('discovery', `The address redirects to ${job.root}. That address is used for this capture.`, job.url, 'info');
          if (res.status >= 400) issue('page', `The start page answered HTTP ${res.status}. The site may block automated browsers.`, job.root, 'warning');
        } catch (e) {
          if (isStop(e) || isBrowserCrashError(e)) throw e;
          throw new Error(`The website could not be reached: ${e.message}`);
        }
        root = job.root;
      }
      await update('discovering', 'Discovering pages and checking crawl rules');
      const queue = job.pages.length ? job.pages : [{ url: root, depth: 0, source: 'Start page', selected: wanted(root), status: 'discovered' }];
      job.pages = queue;
      const seen = new Set(queue.map(q => pageKey(q.url)));
      const addPage = (url, depth, source) => {
        const key = pageKey(url);
        if (seen.has(key)) return true;
        if (queue.length >= job.settings.maxPages) {
          job.discoveryLimited = true;
          return false;
        }
        seen.add(key);
        queue.push({ url, depth, source, selected: true, status: 'discovered' });
        return true;
      };

      if (job.settings.mode === 'multi' && queue.length === 1) {
        const rootUrl = new URL(root);
        const rules = await robotsFor(root);
        const sitemaps = [rootUrl.origin + '/sitemap.xml', rootUrl.origin + '/sitemap_index.xml', rootUrl.origin + '/wp-sitemap.xml', ...(rules !== 'deny' ? rules.getSitemaps() : [])];
        const visited = new Set();
        while (sitemaps.length && visited.size < 12 && queue.length < job.settings.maxPages) {
          const url = sitemaps.shift();
          if (visited.has(url)) continue;
          visited.add(url);
          try {
            if (!sameSite(url, root, { subdomains: true })) continue;
            const r = await safeFetch(url, { validate, maxBytes: 2000000 });
            if (r.status !== 200) continue;
            const $ = load(r.body.toString(), { xml: true });
            const isIndex = $('sitemapindex').length > 0;
            for (const el of $('loc').toArray()) {
              let loc;
              try { loc = normalize($(el).text().trim(), url); } catch { continue; }
              if (isIndex) { if (sitemaps.length < 16) sitemaps.push(loc); } else if (wanted(loc) && !addPage(loc, 1, 'Sitemap')) break;
            }
          } catch (e) {
            if (isStop(e) || isBrowserCrashError(e)) throw e;
          }
        }
      }

      const ctx = await context('desktop');
      try {
        for (let i = 0; i < queue.length; i++) {
          check();
          const item = queue[i];
          if (item.scanned) continue;
          if (!(await allowed(item.url))) {
            Object.assign(item, { status: 'excluded', selected: false, error: 'Blocked by robots.txt or unavailable crawl rules', scanned: true });
            continue;
          }
          await update('discovering', `Reading page ${i + 1} of ${queue.length}: ${new URL(item.url).pathname}`, { done: i, total: queue.length });
          const p = await ctx.newPage();
          try {
            const res = await gotoSafe(p, item.url, { waitUntil: 'domcontentloaded', timeout: 25000 });
            await readyForDiscovery(p);
            item.title = (await p.title()).slice(0, 200);
            item.httpStatus = res?.status();
            item.finalUrl = p.url();
            if (item.httpStatus >= 400) throw new Error(`HTTP ${item.httpStatus}`);
            item.scanned = true;
            const finalKey = pageKey(item.finalUrl);
            if (finalKey !== pageKey(item.url)) {
              const twin = queue.find(q => q !== item && (pageKey(q.url) === finalKey || (q.finalUrl && pageKey(q.finalUrl) === finalKey)));
              if (twin) {
                Object.assign(item, { status: 'excluded', selected: false, error: `Redirects to ${new URL(item.finalUrl).pathname}, which is already listed` });
                continue;
              }
              seen.add(finalKey);
            }
            if (job.settings.mode === 'multi' && item.depth < job.settings.depth) {
              const links = await p.locator('a[href]').evaluateAll(a => a.map(x => x.href));
              for (const raw of links) {
                let url;
                try { url = normalize(raw); } catch { continue; }
                if (wanted(url) && !addPage(url, item.depth + 1, 'Page link')) break;
              }
            }
          } catch (e) {
            if (isStop(e) || isBrowserCrashError(e)) throw e;
            Object.assign(item, { status: 'failed', selected: false, error: e.message.split('\n')[0], scanned: true });
            issue('page', e.message.split('\n')[0], item.url);
          } finally {
            await p.close().catch(() => {});
          }
          await checkpoint(job);
          await sleep(job.settings.delayMs);
        }
      } finally {
        await ctx.close().catch(() => {});
      }
      const eligible = queue.filter(q => q.status !== 'excluded' && q.status !== 'failed').length;
      job.discoveryNote = `Found ${queue.length} candidate page${queue.length === 1 ? '' : 's'} (${eligible} eligible) within the configured depth, scope and page limit.${job.discoveryLimited ? ' The page limit was reached; raise it in Advanced settings to find more.' : ''}`;
      if (!eligible) throw new Error('No pages could be opened. Check the Issues tab: the site may block automated browsers or be unreachable from this server.');
      if (!job.quick) {
        job.status = 'review';
        await update('review', 'Discovery finished. Choose the pages to capture.', null);
        return job;
      }
      job.task = 'capture';
    }

    // ================================ CAPTURE ================================
    const targets = job.pages.filter(p => p.selected && p.status !== 'excluded');
    let done = targets.filter(p => p.status === 'captured').length;
    for (const page of targets) {
      check();
      if (page.status === 'captured') continue;
      if (!(await allowed(page.url))) {
        Object.assign(page, { status: 'failed', error: 'Blocked by crawl restrictions' });
        continue;
      }
      page.path = outputPath(page.url, root);
      page.key = hash(page.url);
      for (let attempt = 0; attempt < 3; attempt++) {
        page.states = [];
        page.designTruthByViewport = {};
        page.designStateTruth = [];
        const snapshots = [];
        try {
          for (const [index, v] of job.settings.viewports.entries()) {
            await update('capturing', `Capturing ${new URL(page.url).pathname} · ${v}`, { done, total: targets.length });
            const ctx = await context(v);
            const p = await ctx.newPage();
            p.on('console', m => { if (m.type() === 'error') issue('console', m.text(), page.url); });
            p.on('pageerror', e => issue('console', e.message, page.url));
            try {
              const res = await gotoSafe(p, page.url, { waitUntil: 'domcontentloaded', timeout: 30000 });
              if ((res?.status() || 0) >= 400) throw new Error(`HTTP ${res.status()}`);
              await ready(p);
              const dynamics = await annotateDynamicStructures(p);
              const shadowRoots = await materializeOpenShadowRoots(p);
              page.finalUrl = p.url();
              page.httpStatus = res?.status();
              page.title = (await p.title()).slice(0, 200);
              try {
                const vp = job.settings.dimensions?.[v] || viewports[v];
                page.designTruthByViewport[v] = await captureDesignTruth(p, {
                  projectId: job.figma?.projectId || job.id,
                  route: page.finalUrl || page.url,
                  viewport: { ...vp, dpr: 1 },
                  theme: 'default',
                  state: 'default',
                });
              } catch (e) {
                if (isBrowserCrashError(e)) throw e;
                issue('verification', `Figma design-truth capture at ${v} could not finish: ${e.message.split('\n')[0]}`, page.url, 'warning');
              }
              const rasterizedCanvases = await rasterizeSafeCanvases(p);
              if (shadowRoots && index === 0) issue('interaction', `${shadowRoots} open Shadow DOM root${shadowRoots === 1 ? '' : 's'} materialized using declarative shadow DOM for the static export.`, page.url, 'info');
              if (rasterizedCanvases && index === 0) issue('media', `${rasterizedCanvases} canvas/WebGL surface${rasterizedCanvases === 1 ? '' : 's'} rasterized to a local image for static export fidelity.`, page.url, 'info');
              if (index === 0 && (dynamics.sliders || dynamics.hoverMenus)) issue('interaction', `${dynamics.sliders || 0} live slider/carousel structure${dynamics.sliders === 1 ? '' : 's'} and ${dynamics.hoverMenus || 0} hover-menu relationship${dynamics.hoverMenus === 1 ? '' : 's'} annotated before framework cleanup${dynamics.autoplay ? `; ${dynamics.autoplay} hero/autoplay candidate${dynamics.autoplay === 1 ? '' : 's'} can self-recover in the export` : ''}.`, page.url, 'info');
              page.textByViewport ||= {};
              page.metricsByViewport ||= {};
              page.textByViewport[v] = (await p.locator('body').innerText().catch(() => '')).slice(0, 100000);
              page.metricsByViewport[v] = await pageMetrics(p);
              const snapshotFile = `${page.key}-${v}.html`;
              await fs.writeFile(path.join(dir, 'pages', snapshotFile), await p.content());
              snapshots.push({ viewport: v, file: snapshotFile, text: page.textByViewport[v], metrics: page.metricsByViewport[v] });
              if (index === 0) {
                // The route is stable across viewport snapshots. The canonical DOM is selected
                // after every requested viewport has been rendered so responsive sites do not
                // lose sections that only materialise on tablet/mobile.
                page.path = outputPath(page.finalUrl || page.url, root);
              }
              await screenshot(p, `${page.key}-${v}-source.png`);
              // Safe semantic controls only; never follow links, submit forms, or click arbitrary text.
              const controls = p.locator('button[aria-expanded][aria-controls]:not([type="submit"]),details > summary,[role="tab"][aria-controls]:not(a),[data-next][aria-controls],[data-prev][aria-controls],[data-sitemirror-hover-control="true"]');
              const total = Math.min(await controls.count(), 18);
              for (let k = 0, taken = 0; k < total && taken < 4; k++) {
                const control = controls.nth(k);
                if (!(await control.isVisible().catch(() => false))) continue;
                const aria = await control.getAttribute('aria-controls');
                if (aria && !/^[a-zA-Z0-9_-]+$/.test(aria)) continue;
                const direction = await control.getAttribute('data-next') ? 'next' : await control.getAttribute('data-prev') ? 'prev' : '';
                const hoverState = await control.getAttribute('data-sitemirror-hover-control') === 'true';
                const selector = hoverState ? '[data-sitemirror-hover-control="true"]' : direction && aria ? `[data-${direction}][aria-controls="${aria}"]` : aria ? `[aria-controls="${aria}"]` : 'details > summary';
                const nth = await control.evaluate((el, selector) => [...document.querySelectorAll(selector)].indexOf(el), selector);
                if (nth < 0) continue;
                const state = `state-${taken}`;
                try {
                  if (hoverState) await control.hover({ timeout: 2000 });
                  else await control.click({ timeout: 2000, noWaitAfter: true });
                  await sleep(hoverState ? 320 : 220);
                  await screenshot(p, `${page.key}-${v}-${state}-source.png`);
                  page.states.push({ viewport: v, state, selector, nth, action: hoverState ? 'hover' : 'click', label: ((await control.innerText().catch(() => '')) || selector).trim().slice(0, 60) });
                  try {
                    const vp = job.settings.dimensions?.[v] || viewports[v];
                    const stateScreen = await captureDesignTruth(p, {
                      projectId: job.figma?.projectId || job.id,
                      route: page.finalUrl || page.url,
                      viewport: { ...vp, dpr: 1 },
                      theme: 'default',
                      state,
                    });
                    page.designStateTruth.push({ viewport: v, state, selector, screen: stateScreen });
                  } catch (e) {
                    if (isBrowserCrashError(e)) throw e;
                    issue('verification', `Figma state truth for "${state}" at ${v} could not finish: ${e.message.split('\n')[0]}`, page.url, 'warning');
                  }
                  taken++;
                  await gotoSafe(p, page.finalUrl || page.url, { waitUntil: 'domcontentloaded', timeout: 25000 });
                  await ready(p);
                  await annotateDynamicStructures(p);
                } catch (e) {
                  if (isStop(e) || isBrowserCrashError(e)) throw e;
                  issue('interaction', `Could not capture the "${selector}" state: ${e.message.split('\n')[0]}`, page.url);
                }
              }
            } finally {
              await ctx.close().catch(() => {});
            }
          }
          const canonical = chooseCanonicalSnapshot(snapshots, job.settings.viewports[0]);
          if (!canonical) throw new Error('No rendered HTML snapshot was produced.');
          await fs.copyFile(path.join(dir, 'pages', canonical.file), path.join(dir, 'pages', page.key + '.html'));
          page.canonicalViewport = canonical.viewport;
          page.text = canonical.text || '';
          page.contentHash = hash(page.text);
          if (canonical.viewport !== job.settings.viewports[0]) {
            const firstText = Number(page.metricsByViewport?.[job.settings.viewports[0]]?.textLength || 0);
            const chosenText = Number(canonical.metrics?.textLength || 0);
            const gain = firstText ? Math.max(0, Math.round(((chosenText - firstText) / firstText) * 100)) : 0;
            issue('content', `Responsive DOM recovery selected the ${canonical.viewport} rendered snapshot as the clean export base${gain ? ` because it contained ${gain}% more visible content` : ''}. CSS media queries remain responsive at all requested widths.`, page.url, 'info');
          }
          if (job.pages.some(x => x !== page && x.contentHash && x.contentHash === page.contentHash)) issue('discovery', 'This page has the same text as another captured page.', page.url, 'info');
          page.status = 'captured';
          page.error = undefined;
          done++;
          await checkpoint(job);
          break;
        } catch (e) {
          if (isStop(e) || isBrowserCrashError(e)) throw e;
          page.status = 'failed';
          page.error = e.message.split('\n')[0];
          if (attempt === 2) issue('page', page.error, page.url);
          else {
            issue('page', `Page capture attempt ${attempt + 1}/3 failed transiently; retrying automatically: ${page.error}`, page.url, 'info');
            await sleep(700 * (attempt + 1));
          }
        }
      }
      await sleep(job.settings.delayMs);
    }

    const captured = job.pages.filter(p => p.status === 'captured' && p.selected);
    if (!captured.length) throw new Error('No pages could be captured. Open the Issues tab for the reason, then retry.');

    // ============================ LOCALISE & REWRITE ============================
    await update('downloading', 'Resolving stylesheet, image and font dependencies', null);
    // Do not dump every network response into the frontend ZIP. Assets are now written
    // on demand by the HTML/CSS rewriter, so the package contains only referenced files.
    await update('rewriting', 'Rewriting page links and asset references');
    for (const [i, page] of captured.entries()) {
      await update('rewriting', `Rewriting ${i + 1} of ${captured.length}: ${new URL(page.url).pathname}`, { done: i, total: captured.length });
      const html = await assets.html(await fs.readFile(path.join(dir, 'pages', page.key + '.html'), 'utf8'), page);
      const out = path.join(dir, 'export', page.path);
      await fs.mkdir(path.dirname(out), { recursive: true });
      await fs.writeFile(out, html);
    }
    await fs.mkdir(path.join(dir, 'export/assets/js'), { recursive: true });
    await fs.writeFile(path.join(dir, 'export/assets/js/sitemirror-runtime.js'), RUNTIME_JS);

    if (!captured.some(p => p.path === 'index.html')) {
      const $ = load('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Captured pages</title><style>body{font:16px/1.6 system-ui,sans-serif;max-width:720px;margin:48px auto;padding:0 20px;color:#111}a{color:#0a7a55}li{margin:6px 0}</style></head><body><h1>Captured pages</h1><ul></ul></body></html>');
      for (const p of captured) $('ul').append($('<li>').append($('<a>').attr('href', p.path).text(p.title || p.url)));
      await fs.writeFile(path.join(dir, 'export/index.html'), $.html());
    }

    // ================================ VERIFY ================================
    await update('validating', 'Comparing the source and exported pages', { done: 0, total: captured.length });
    const exportRoot = path.join(dir, 'export');
    const server = http.createServer(async (req, res) => {
      try {
        let f = inside(exportRoot, decodeURIComponent(new URL(req.url, 'http://local').pathname).slice(1));
        if ((await fs.stat(/*turbopackIgnore: true*/ f)).isDirectory()) f = path.join(/*turbopackIgnore: true*/ f, 'index.html');
        res.setHeader('Content-Type', mime.lookup(f) || 'application/octet-stream');
        res.end(await fs.readFile(/*turbopackIgnore: true*/ f));
      } catch {
        res.writeHead(404);
        res.end();
      }
    });
    await new Promise(r => server.listen(0, '127.0.0.1', r));
    const localOrigin = `http://127.0.0.1:${server.address().port}`;
    job.comparisons = [];
    try {
      for (const [pi, page] of captured.entries()) {
        await update('validating', `Verifying ${new URL(page.url).pathname}`, { done: pi, total: captured.length });
        for (const v of job.settings.viewports) {
          check();
          const vp = job.settings.dimensions?.[v] || viewports[v];
          const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, serviceWorkers: 'block', isMobile: v === 'mobile', hasTouch: v === 'mobile' || v === 'tablet' });
          ctx.setDefaultTimeout(15000);
          await ctx.routeWebSocket('**/*', ws => ws.close());
          await ctx.route('**/*', r => {
            if (new URL(r.request().url()).origin === localOrigin && r.request().method() === 'GET') return r.continue();
            issue('remote', 'The export tried to load an external resource (blocked).', r.request().url(), 'info');
            return r.abort();
          });
          const p = await ctx.newPage();
          const failures = [];
          p.on('pageerror', e => failures.push(e.message));
          p.on('response', r => { if (r.status() >= 400) failures.push(`HTTP ${r.status()}: ${r.url().replace(localOrigin, '')}`); });
          try {
            await p.goto(localOrigin + '/' + page.path, { waitUntil: 'domcontentloaded' });
            await ready(p);
            const text = await p.locator('body').innerText().catch(() => '');
            const sourceText = page.textByViewport?.[v] || page.text || '';
            const missingText = sourceText.split('\n').map(x => x.trim()).filter(x => x.length > 20 && !text.includes(x)).slice(0, 20);
            const sourceMetrics = page.metricsByViewport?.[v] || null;
            const exportMetrics = await pageMetrics(p);
            compareMetrics(sourceMetrics, exportMetrics, page.url, v);
            const overflow = await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
            if (overflow) issue('layout', `Horizontal overflow at ${v} width.`, page.url);
            if (missingText.length) issue('content', `${missingText.length} text block${missingText.length === 1 ? '' : 's'} differ from the source at ${v}.`, page.url);
            const compare = async (state = 'default') => {
              const suffix = state === 'default' ? '' : `-${state}`;
              const source = `${page.key}-${v}${suffix}-source.png`, exported = `${page.key}-${v}${suffix}-export.png`, diff = `${page.key}-${v}${suffix}-diff.png`;
              await screenshot(p, exported);
              const a = PNG.sync.read(await fs.readFile(path.join(dir, 'screenshots', source)));
              const b = PNG.sync.read(await fs.readFile(path.join(dir, 'screenshots', exported)));
              if (a.width !== b.width || a.height !== b.height) {
                issue('verification', `Screenshot sizes differ at ${v} (${state}); pixel comparison skipped.`, page.url);
                return;
              }
              const d = new PNG({ width: a.width, height: a.height });
              const count = pixelmatch(a.data, b.data, d.data, a.width, a.height, { threshold: 0.15 });
              await fs.writeFile(path.join(dir, 'screenshots', diff), PNG.sync.write(d));
              const difference = Math.round((count / (a.width * a.height)) * 10000) / 100;
              job.comparisons.push({ page: page.url, viewport: v, state, source, exported, diff, difference, overflow, missingText, consoleErrors: [...failures], sourceMetrics, exportMetrics });
              if (difference > 5) issue('visual', `${difference}% of pixels differ at ${v} (${state === 'default' ? 'default state' : state}). Review the visual comparison.`, page.url);
            };
            await compare();
            for (const state of page.states.filter(s => s.viewport === v)) {
              try {
                const target = p.locator(state.selector).nth(state.nth || 0);
                if (state.action === 'hover') await target.hover({ timeout: 2000 });
                else await target.click({ timeout: 2000 });
                await sleep(state.action === 'hover' ? 320 : 220);
                await compare(state.state);
                await p.reload({ waitUntil: 'domcontentloaded' });
                await ready(p);
              } catch (e) {
                if (isStop(e) || isBrowserCrashError(e)) throw e;
                issue('interaction', `The "${state.label}" state could not be reproduced in the export.`, page.url, 'warning');
              }
            }
            for (const error of failures) issue('verification', error, page.url, /HTTP 404/.test(error) ? 'warning' : 'info');
            const links = await p.locator('a[href]').evaluateAll(a => a.map(x => x.href));
            for (const link of links) {
              if (!link.startsWith(localOrigin)) continue;
              const dest = decodeURIComponent(new URL(link).pathname).slice(1);
              try {
                let local = inside(exportRoot, dest);
                const st = await fs.stat(local);
                if (st.isDirectory()) local = path.join(local, 'index.html');
                await fs.access(local);
              } catch {
                issue('link', 'Broken local link: /' + dest, page.url, 'warning');
              }
            }
          } catch (e) {
            if (isStop(e) || isBrowserCrashError(e)) throw e;
            issue('verification', `Verification at ${v} could not finish: ${e.message.split('\n')[0]}`, page.url, 'warning');
          } finally {
            await ctx.close().catch(() => {});
          }
        }
        await checkpoint(job);
      }
    } finally {
      await new Promise(r => server.close(r));
    }

    // ========================== FIGMA DESIGN COMPILER ==========================
    await update('building', 'Compiling editable Figma design protocol', null);
    try {
      await compileFigmaArtifacts(job, {
        dir,
        engineVersion: '5.4.0',
        pluginDir: path.join(PROJECT_ROOT, 'figma-plugin'),
      });
    } catch (e) {
      issue('verification', `Figma export could not be built: ${e.message.split('\n')[0]}`, job.url, 'warning');
      job.figma = { ...(job.figma || {}), status: 'failed', error: e.message.split('\n')[0] };
    }

    // ================================ PACKAGE ================================
    await update('building', 'Writing reports and packaging the frontend project', null);
    issue('interaction', 'Exports include local fallbacks for native details, ARIA toggles/tabs, Bootstrap/Elementor controls and common slider previous/next controls. Adaptive mode keeps recognised local UI-library scripts but removes framework hydration/application runtimes.', job.url, 'info');
    const bySeverity = s => job.issues.filter(i => i.severity === s).length;
    const report = {
      version: 4, generatedAt: new Date().toISOString(), source: job.url, capturedFrom: root, settings: job.settings, browser: job.browser,
      summary: { pages: captured.length, failedPages: job.pages.filter(p => p.status === 'failed').length, assets: job.assets.filter(a => a.status === 'downloaded').length, failedAssets: job.assets.filter(a => a.status === 'failed').length, errors: bySeverity('error'), warnings: bySeverity('warning'), notes: bySeverity('info') },
      discoveryNote: job.discoveryNote, issues: job.issues, comparisons: job.comparisons, figma: job.figma || null,
      verification: { browser: 'Chromium', deviceScaleFactor: 1, screenshotScope: 'Viewport at scroll position 0,0 plus structural full-document metrics', pixelThreshold: 0.15, animations: 'Disabled only for verification screenshots; exported animation CSS is preserved', masks: ['video', 'canvas'], note: 'Moving video/canvas pixels are masked for pixel comparison and verified separately by element/hero/document metrics. Missing text is compared source-vs-export at the same viewport.' },
    };
    const manifest = { pages: job.pages.map(({ text, textByViewport, metricsByViewport, ...p }) => p), assets: job.assets };
    for (const [name, data] of Object.entries({ 'capture-report.json': report, 'capture-manifest.json': manifest, 'verification-results.json': report.verification })) await fs.writeFile(path.join(exportRoot, name), JSON.stringify(data, null, 2));
    await fs.writeFile(path.join(exportRoot, 'README.md'), `# Captured frontend

Source: ${job.url}
Captured: ${new Date().toISOString()} with AiZone SiteMirror

## Run it locally
Serve this folder over HTTP (double-clicking the HTML files will not load assets correctly):

    npx serve .            # or: python3 -m http.server 8080

## What is inside
- \`index.html\` and one folder per captured page
- \`assets/\` — only localised CSS, images, fonts, media and scripts actually referenced by the exported pages

Capture reports, manifests, verification data and Figma technical artifacts are separate SiteMirror downloads; they are intentionally not bundled into the clean frontend ZIP.

## Before you publish
This is a public frontend snapshot, not the original backend or WordPress source.
Forms, logins, search, checkout and remote APIs need a backend. Each page carries a
Content-Security-Policy meta tag that blocks outbound requests and form posts; remove or
edit it once you connect real services. By default source-domain canonical/hreflang/JSON-LD references are neutralised; regenerate structured data and
licences for fonts/images before going live.
`);
    const zip = new JSZip();
    const packageOnlySiteFiles = new Set(['capture-report.json', 'capture-manifest.json', 'verification-results.json', 'README.md']);
    async function add(folder, prefix = '') {
      for (const entry of await fs.readdir(folder, { withFileTypes: true })) {
        if (!prefix && packageOnlySiteFiles.has(entry.name)) continue;
        const name = prefix + entry.name;
        const full = path.join(folder, entry.name);
        if (entry.isDirectory()) await add(full, name + '/');
        else zip.file(name, lazyFile(full), { compression: COMPRESSED.test(name) ? 'STORE' : 'DEFLATE' });
      }
    }
    await add(exportRoot);
    const zipTmp = path.join(dir, 'frontend.zip.tmp');
    await new Promise((resolve, reject) => {
      zip.generateNodeStream({ streamFiles: true, compression: 'DEFLATE', compressionOptions: { level: 6 } })
        .on('error', reject)
        .pipe(createWriteStream(zipTmp))
        .on('finish', resolve)
        .on('error', reject);
    });
    await fs.rename(zipTmp, path.join(dir, 'frontend.zip'));

    const problems = job.issues.filter(i => i.severity !== 'info').length;
    job.status = problems ? 'ready_with_warnings' : 'ready';
    job.stage = job.status;
    job.progress = null;
    job.activity = `${captured.length} page${captured.length === 1 ? '' : 's'} captured${problems ? `, ${problems} item${problems === 1 ? '' : 's'} to review` : ' with no warnings'}.`;
    job.finishedAt = Date.now();
    await checkpoint(job);
    return job;
  } finally {
    clearTimeout(deadlineTimer);
    // Chromium is process-wide and persistent. Per-job browser contexts are closed above;
    // the supervisor owns the browser lifecycle and keeps it warm for the next capture.
  }
}

