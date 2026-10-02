// Localises every resource a captured page depends on (stylesheets, images, fonts, scripts)
// and rewrites HTML/CSS references to point at the downloaded copies.
import { load } from 'cheerio';
import postcss from 'postcss';
import valueParser from 'postcss-value-parser';
import parseSrcset from 'parse-srcset';
import mime from 'mime-types';
import fs from 'node:fs/promises';
import path from 'node:path';
import { normalize, tracking, safeFetch, pageKey, sameSite } from './security.mjs';
import { hash, relative, pageHref } from './paths.mjs';

const exportCsp = mode => `default-src 'self' data: blob:; script-src 'self'${mode === 'safe' ? '' : " 'unsafe-inline'"}; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; media-src 'self' data: blob:; connect-src 'none'; form-action 'none'; frame-src 'none'; object-src 'none'; base-uri 'none'`;
const TRACKING_CODE = /(?:gtag\s*\(|fbq\s*\(|clarity\s*\(|googletagmanager|google-analytics|doubleclick|hotjar|segment\.(?:com|io)|googlesyndication|adservice\.google)/i;

function folderFor(type) {
  if (type.includes('css')) return 'css';
  if (/javascript|ecmascript/.test(type)) return 'js';
  if (type.startsWith('image')) return 'images';
  if (/font|woff|otf|ttf/.test(type)) return 'fonts';
  return 'media';
}

function runtimeMirrorPath(url, job) {
  try {
    if (!sameSite(url, job.root || job.url, { subdomains: job.settings.subdomains })) return null;
    const u = new URL(url);
    const pathname = u.pathname.replace(/^\/+/, '');
    if (!pathname || pathname.split('/').some(part => part === '..')) return null;
    // Preserve exact framework/static paths only when the path is portable and predictable.
    // This is primarily for Next/Vite/Webpack runtime chunk loading after the HTML is exported.
    if (!/^[A-Za-z0-9._~!$&'()+,;=@%/-]+$/.test(pathname)) return null;
    const looksStatic = /\.[A-Za-z0-9]{1,8}$/.test(pathname) || /^(?:_next|assets|static|build|dist|wp-content|wp-includes)\//i.test(pathname);
    return looksStatic ? pathname : null;
  } catch {
    return null;
  }
}

export class Assets {
  constructor(job, dir, validate, issue, check) {
    Object.assign(this, { job, dir, validate, issue, check });
    this.map = new Map(job.assets.map(a => [a.url, a]));
    this.bytes = job.assets.reduce((n, a) => n + (a.size || 0), 0);
    this.processing = new Set();
    this.pagesByKey = null;
  }

  sync() {
    this.job.assets = [...this.map.values()];
  }

  async remember(url, res) {
    const known = this.map.get(url);
    if (known?.status === 'downloaded') return known;
    // A Range response is useful to Chromium while it plays a video, but it is only a fragment.
    // Never save that fragment as the exported media file; the rewriter later downloads the full asset.
    if (res.status === 206) return null;
    if (this.map.size >= 3000) throw new Error('Asset count limit (3,000) reached.');
    if (res.status < 200 || res.status >= 300) throw new Error(`HTTP ${res.status}`);
    const type = String(res.headers['content-type'] || mime.lookup(new URL(url).pathname) || 'application/octet-stream').split(';')[0].trim().toLowerCase();
    if (type.includes('text/html')) return null;
    this.bytes += res.body.length;
    if (this.bytes > this.job.settings.maxBytes) throw new Error('Total asset size budget reached. Increase the asset budget in Advanced settings.');
    const ext = String(mime.extension(type) || path.extname(new URL(url).pathname).slice(1) || 'bin').replace(/[^a-z0-9]/gi, '').toLowerCase() || 'bin';
    const asset = { url, finalUrl: res.url, path: `assets/${folderFor(type)}/${hash(url)}.${ext}`, mirrorPath: runtimeMirrorPath(res.url || url, this.job), type, size: res.body.length, status: 'downloaded' };
    await fs.mkdir(path.join(this.dir, 'raw-assets'), { recursive: true });
    await fs.writeFile(path.join(this.dir, 'raw-assets', hash(url)), res.body);
    this.map.set(url, asset);
    this.sync();
    return asset;
  }

  async fetch(url) {
    this.check();
    const known = this.map.get(url);
    if (known?.status === 'downloaded') return known;
    try {
      if (tracking.test(url)) throw new Error('Tracking resource excluded.');
      // Hero videos, animated media and modern JS bundles regularly exceed the old 10 MB cap.
      // Keep a hard per-resource ceiling while respecting the project's total asset budget.
      const perAsset = Math.min(this.job.settings.maxBytes, 64 * 1024 * 1024);
      let r, last;
      for (let attempt = 0; attempt < 2; attempt++) {
        try {
          r = await safeFetch(url, { validate: this.validate, maxBytes: perAsset, timeout: attempt ? 40000 : 25000 });
          break;
        } catch (e) {
          last = e;
          if (!/timed out|ECONNRESET|socket hang up|reset/i.test(e.message) || attempt) throw e;
          await new Promise(resolve => setTimeout(resolve, 300));
        }
      }
      if (!r) throw last || new Error('Download failed.');
      return await this.remember(url, r);
    } catch (e) {
      if (/cancelled|runtime limit/i.test(e.message)) throw e;
      const a = { url, path: null, size: 0, status: 'failed', error: e.message };
      this.map.set(url, a);
      this.sync();
      this.issue('asset', `Could not download: ${e.message}`, url, tracking.test(url) ? 'info' : 'warning');
      return a;
    }
  }

  /** Reuse a previously downloaded response across desktop/tablet/mobile passes. */
  async cached(url) {
    const a = this.map.get(url);
    if (!a || a.status !== 'downloaded') return null;
    try {
      const body = await fs.readFile(path.join(this.dir, 'raw-assets', hash(a.url)));
      return { status: 200, headers: { 'content-type': a.type || 'application/octet-stream' }, body, url: a.finalUrl || a.url, cached: true };
    } catch {
      return null;
    }
  }

  /** Download a referenced resource and return the relative path to use from `from`. */
  async ref(raw, base, from, { preferMirror = false } = {}) {
    if (!raw || /^(data:|blob:|#|about:|javascript:)/i.test(raw.trim())) return raw;
    let url;
    try {
      url = normalize(raw, base);
    } catch {
      return raw;
    }
    const a = await this.fetch(url);
    if (a?.path) {
      await this.write(a);
      return relative(from, preferMirror && a.mirrorPath ? a.mirrorPath : a.path) + new URL(raw, base).hash;
    }
    return new URL(raw, base).href;
  }

  async css(text, base, from) {
    let root;
    try {
      root = postcss.parse(text);
    } catch {
      this.issue('css', 'A stylesheet could not be parsed; its references were left unchanged.', base, 'warning');
      return text;
    }
    const work = [];
    root.walkDecls(d => work.push({ node: d, field: 'value' }));
    root.walkAtRules('import', n => work.push({ node: n, field: 'params', isImport: true }));
    for (const item of work) {
      const ast = valueParser(item.node[item.field]);
      const targets = [];
      ast.walk(n => {
        if (n.type !== 'function') return;
        const fn = n.value.toLowerCase();
        if (fn === 'url') {
          if (n.nodes[0]) targets.push(n.nodes[0]);
          return false;
        }
        if (fn === 'image-set' || fn === '-webkit-image-set') for (const child of n.nodes) if (child.type === 'string') targets.push(child);
      });
      if (item.isImport && ast.nodes[0]?.type === 'string') targets.push(ast.nodes[0]);
      for (const n of targets) n.value = await this.ref(n.value, base, from);
      item.node[item.field] = ast.toString();
    }
    return root.toString();
  }

  async write(a) {
    if (!a.path || this.processing.has(a.url)) return;
    this.processing.add(a.url);
    const out = path.join(this.dir, 'export', a.path);
    await fs.mkdir(path.dirname(out), { recursive: true });
    const raw = await fs.readFile(path.join(this.dir, 'raw-assets', hash(a.url)));
    let data = raw;
    if (a.type === 'text/css') data = Buffer.from(await this.css(raw.toString(), a.finalUrl || a.url, a.path));
    await fs.writeFile(out, data);
    if (a.mirrorPath && a.mirrorPath !== a.path) {
      const mirror = path.join(this.dir, 'export', a.mirrorPath);
      await fs.mkdir(path.dirname(mirror), { recursive: true });
      const mirroredData = a.type === 'text/css' ? Buffer.from(await this.css(raw.toString(), a.finalUrl || a.url, a.mirrorPath)) : raw;
      await fs.writeFile(mirror, mirroredData);
    }
  }

  capturedPage(url) {
    if (!this.pagesByKey) {
      this.pagesByKey = new Map();
      for (const p of this.job.pages) {
        if (p.status !== 'captured' || !p.path) continue;
        this.pagesByKey.set(pageKey(p.url), p);
        if (p.finalUrl) this.pagesByKey.set(pageKey(p.finalUrl), p);
      }
    }
    return this.pagesByKey.get(pageKey(url));
  }

  async html(raw, page) {
    const $ = load(raw);
    const baseHref = $('base[href]').attr('href');
    const base = baseHref ? new URL(baseHref, page.finalUrl || page.url).href : page.finalUrl || page.url;
    const from = page.path;

    $('base,meta[http-equiv="refresh" i],meta[http-equiv="Content-Security-Policy" i],link[rel="manifest"],link[rel="preconnect"],link[rel="dns-prefetch"],link[rel="modulepreload"],link[rel="prefetch"],link[rel="prerender"]').remove();

    $('iframe,object,embed').each((_, el) => {
      const src = $(el).attr('src') || $(el).attr('data') || '';
      const kind = /youtube|vimeo/i.test(src) ? 'A video embed' : /google\.[a-z.]+\/maps|maps\.google/i.test(src) ? 'A map embed' : 'Embedded content';
      this.issue('remote', `${kind} was removed; it depends on a remote service. Re-add it after export.`, src || page.url, 'warning');
      $(el).replaceWith(`<div data-sitemirror-embed="removed" style="display:flex;align-items:center;justify-content:center;min-height:120px;background:#f3f4f6;color:#6b7280;font:14px system-ui;border:1px dashed #d1d5db;border-radius:8px">${kind} (removed in snapshot)</div>`);
    });

    let executable = 0;
    for (const el of $('script').toArray()) {
      const s = $(el);
      const type = (s.attr('type') || '').toLowerCase();
      if (type === 'application/ld+json') {
        if (this.job.settings.seoMode === 'source') {
          this.issue('seo', 'Structured data (JSON-LD) still references the source site; review before publishing.', page.url, 'info');
        } else {
          s.remove();
        }
        continue;
      }
      if (type && !/javascript|module|ecmascript/.test(type)) continue; // templates, JSON blobs
      executable++;
      const mode = this.job.settings.scripts || 'adaptive';
      const src = s.attr('src');
      if (src) {
        let absolute = '';
        try { absolute = new URL(src, base).href; } catch { /* invalid source */ }
        const firstParty = absolute && sameSite(absolute, this.job.root || this.job.url, { subdomains: this.job.settings.subdomains });
        const keep = !tracking.test(absolute || src) && (mode === 'preserve' || (mode === 'adaptive' && firstParty));
        const dest = await this.ref(src, base, from, { preferMirror: !!firstParty && keep });
        if (keep) {
          s.attr('src', dest).removeAttr('integrity').removeAttr('crossorigin').removeAttr('nonce');
          continue;
        }
        s.remove();
        continue;
      }
      const code = s.html() || '';
      if (mode !== 'safe' && !TRACKING_CODE.test(code)) {
        s.removeAttr('nonce').removeAttr('integrity').removeAttr('crossorigin');
        continue;
      }
      s.remove();
    }
    if (executable) {
      const mode = this.job.settings.scripts || 'adaptive';
      this.issue('script', mode === 'safe'
        ? 'Source scripts were removed; rendered HTML/CSS/media and local interaction fallbacks are used.'
        : mode === 'adaptive'
          ? 'Adaptive fidelity kept first-party bootstrap scripts and removed tracking/third-party executable scripts. Outbound APIs remain blocked.'
          : 'Preserve mode kept non-tracking scripts where they could be localised. Framework network APIs may still need manual reconstruction.', this.job.root || this.job.url, 'info');
    }

    $('*').each((_, el) => {
      const n = $(el);
      for (const attr of Object.keys(el.attribs || {})) if (/^on/i.test(attr) || ['nonce', 'integrity', 'crossorigin'].includes(attr)) n.removeAttr(attr);
      if (n.attr('href')?.trim().toLowerCase().startsWith('javascript:')) n.attr('href', '#').attr('data-sitemirror-blocked', 'true');
    });

    // Translate common framework controls into the semantic ARIA pattern understood by
    // the local safe runtime. This keeps many Bootstrap / Elementor menus, collapses,
    // off-canvas panels and tabs usable even after the original app JavaScript is removed.
    let upgradedControls = 0, controlSeq = 0;
    const connect = (control, target, kind = '') => {
      if (!control?.length || !target?.length) return;
      let id = target.attr('id');
      if (!id || !/^[a-zA-Z0-9_-]+$/.test(id)) {
        id = `sitemirror-control-${++controlSeq}`;
        target.attr('id', id);
      }
      control.attr('aria-controls', id);
      if (/tab|pill/i.test(kind)) {
        control.attr('role', 'tab');
        if (!control.attr('aria-selected')) control.attr('aria-selected', control.hasClass('active') ? 'true' : 'false');
        target.attr('role', target.attr('role') || 'tabpanel');
      } else if (!control.attr('aria-expanded')) control.attr('aria-expanded', target.hasClass('show') || target.hasClass('open') || target.hasClass('active') ? 'true' : 'false');
      upgradedControls++;
    };
    $('[data-bs-toggle],[data-toggle]').each((_, el) => {
      const control = $(el);
      const kind = (control.attr('data-bs-toggle') || control.attr('data-toggle') || '').toLowerCase();
      let selector = control.attr('data-bs-target') || control.attr('data-target') || '';
      if (!selector && (control.attr('href') || '').startsWith('#')) selector = control.attr('href');
      let target = null;
      if (/^#[a-zA-Z0-9_-]+$/.test(selector)) target = $(selector).first();
      if ((!target || !target.length) && kind === 'dropdown') target = control.closest('.dropdown,.btn-group,li').find('.dropdown-menu').first();
      connect(control, target, kind);
    });
    $('.elementor-menu-toggle,.navbar-toggler').each((_, el) => {
      const control = $(el);
      if (control.attr('aria-controls')) return;
      const parent = control.closest('.elementor-widget-nav-menu,.navbar,header');
      const target = parent.find('.elementor-nav-menu--dropdown,.navbar-collapse').first();
      connect(control, target, 'menu');
    });
    if (upgradedControls) this.issue('interaction', `${upgradedControls} framework control${upgradedControls === 1 ? '' : 's'} ${upgradedControls === 1 ? 'was' : 'were'} converted to local menu/tab/collapse behavior.`, page.url, 'info');

    // Basic local fallback for popular slider/carousel markup. The source library may be gone
    // in safe mode, but previous/next still works on the captured slides.
    let upgradedSliders = 0, sliderSeq = 0;
    const wireSliders = (containerSelector, slideSelector, prevSelector, nextSelector) => {
      $(containerSelector).each((_, el) => {
        const box = $(el);
        const slides = box.find(slideSelector).filter((_, slide) => !$(slide).hasClass('slick-cloned'));
        if (slides.length < 2) return;
        let id = box.attr('id');
        if (!id || !/^[a-zA-Z0-9_-]+$/.test(id)) { id = `sitemirror-slider-${++sliderSeq}`; box.attr('id', id); }
        box.attr('data-sitemirror-slider', 'true');
        slides.each((_, slide) => $(slide).attr('data-slide', 'true'));
        const scope = box.parent();
        const prev = box.find(prevSelector).add(scope.children(prevSelector)).first();
        const next = box.find(nextSelector).add(scope.children(nextSelector)).first();
        if (prev.length) prev.attr('data-prev', 'true').attr('aria-controls', id).attr('role', prev.attr('role') || 'button');
        if (next.length) next.attr('data-next', 'true').attr('aria-controls', id).attr('role', next.attr('role') || 'button');
        upgradedSliders++;
      });
    };
    wireSliders('.carousel', '.carousel-item', '.carousel-control-prev', '.carousel-control-next');
    wireSliders('.swiper,.swiper-container', '.swiper-slide', '.swiper-button-prev', '.swiper-button-next');
    wireSliders('.slick-slider', '.slick-slide', '.slick-prev', '.slick-next');
    wireSliders('.owl-carousel', '.owl-item', '.owl-prev', '.owl-next');
    if (upgradedSliders) this.issue('interaction', `${upgradedSliders} slider/carousel${upgradedSliders === 1 ? '' : 's'} received a local previous/next fallback.`, page.url, 'info');

    for (const el of $('link[href]').toArray()) {
      const n = $(el);
      const rel = (n.attr('rel') || '').toLowerCase();
      if (/stylesheet|icon|apple-touch-icon|mask-icon/.test(rel)) n.attr('href', await this.ref(n.attr('href'), base, from));
      else if (rel === 'preload') {
        if (['style', 'font', 'image'].includes((n.attr('as') || '').toLowerCase())) n.attr('href', await this.ref(n.attr('href'), base, from));
        else n.remove();
      } else if (rel === 'canonical') {
        if (this.job.settings.seoMode === 'source') this.issue('seo', 'The canonical URL still points to the source website; update it before publishing.', page.url, 'info');
        else n.remove();
      } else if (rel === 'alternate' && n.attr('hreflang')) {
        if (this.job.settings.seoMode === 'source') this.issue('seo', 'hreflang alternates still point to the source website.', page.url, 'info');
        else n.remove();
      }
    }

    // Keep social preview images local, but remove source-domain URL assertions when the
    // destination domain is not known yet. This avoids shipping a clone that canonically
    // identifies the original site.
    for (const el of $('meta[property],meta[name]').toArray()) {
      const n = $(el);
      const key = (n.attr('property') || n.attr('name') || '').toLowerCase();
      const content = n.attr('content');
      if (!content) continue;
      if (['og:image','og:image:url','twitter:image','twitter:image:src'].includes(key)) {
        n.attr('content', await this.ref(content, base, from));
      } else if (this.job.settings.seoMode !== 'source' && ['og:url','twitter:url'].includes(key)) {
        n.remove();
      }
    }

    for (const el of $('img,source,video,audio,track,input[type="image"],image,use').toArray()) {
      const n = $(el);
      for (const attr of ['src', 'poster', 'data-src', 'data-lazy-src', 'data-original', 'href', 'xlink:href']) {
        const v = n.attr(attr);
        if (!v || (['href', 'xlink:href'].includes(attr) && v.startsWith('#'))) continue;
        const value = await this.ref(v, base, from);
        n.attr(attr, value);
        if (['data-src', 'data-lazy-src', 'data-original'].includes(attr)) {
          if (el.tagName === 'img') n.attr('src', value);
          else if (el.tagName === 'source') n.attr(n.parent().is('picture') ? 'srcset' : 'src', value);
        }
      }
      for (const attr of ['srcset', 'data-srcset', 'data-lazy-srcset']) {
        const v = n.attr(attr);
        if (!v) continue;
        const values = [];
        for (const s of parseSrcset(v)) values.push((await this.ref(s.url, base, from)) + (s.w ? ` ${s.w}w` : s.d ? ` ${s.d}x` : ''));
        n.attr(attr, values.join(', '));
        if (attr !== 'srcset') n.attr('srcset', values.join(', '));
      }
      n.removeAttr('loading');
    }

    // Common lazy-background conventions used by page builders and sliders.
    for (const el of $('[data-bg],[data-background],[data-background-image],[data-bg-src]').toArray()) {
      const n = $(el);
      for (const attr of ['data-bg', 'data-background', 'data-background-image', 'data-bg-src']) {
        const v = n.attr(attr);
        if (!v) continue;
        const clean = v.replace(/^url\((['"]?)(.*)\1\)$/i, '$2');
        const value = await this.ref(clean, base, from);
        n.attr(attr, value);
        const style = n.attr('style') || '';
        if (!/background(-image)?\s*:/i.test(style)) n.attr('style', `${style}${style && !style.trim().endsWith(';') ? ';' : ''}background-image:url('${value}')`);
      }
    }

    for (const el of $('style').toArray()) $(el).text(await this.css($(el).html() || '', base, from));
    for (const el of $('[style]').toArray()) {
      const val = await this.css(`x{${$(el).attr('style')}}`, base, from);
      $(el).attr('style', val.slice(val.indexOf('{') + 1, val.lastIndexOf('}')));
    }

    let external = 0, uncapturedInternal = 0;
    $('a[href]').each((_, el) => {
      const n = $(el), raw = n.attr('href');
      if (!raw || /^(#|mailto:|tel:|sms:|whatsapp:)/i.test(raw.trim())) return;
      try {
        const absolute = new URL(raw, base);
        const url = normalize(absolute.href);
        const dest = this.capturedPage(url);
        if (dest) {
          n.attr('href', pageHref(from, dest.path) + absolute.hash);
          n.removeAttr('target').removeAttr('rel');
        } else if (sameSite(url, this.job.root || this.job.url, { subdomains: this.job.settings.subdomains })) {
          // Never send an in-app/local preview back to the live source site. Pages that were
          // intentionally not selected resolve to a local explanation page instead.
          n.attr('href', pageHref(from, '__sitemirror/not-captured/index.html'));
          n.attr('data-sitemirror-original-href', absolute.href);
          n.attr('title', n.attr('title') || 'This page was not included in the capture');
          n.removeAttr('target').removeAttr('rel');
          uncapturedInternal++;
        } else {
          n.attr('href', absolute.href).attr('rel', 'noopener noreferrer');
          external++;
        }
      } catch {
        n.attr('href', '#').attr('data-sitemirror-blocked', 'true');
      }
    });
    if (uncapturedInternal) this.issue('link', `${uncapturedInternal} internal link${uncapturedInternal === 1 ? '' : 's'} point to pages that were not selected; they now open a local placeholder instead of the live source site.`, page.url, 'info');
    if (external) this.issue('link', `${external} link${external === 1 ? '' : 's'} point to third-party websites and remain external in the downloaded project. The in-app preview blocks leaving the preview.`, page.url, 'info');

    const forms = $('form');
    if (forms.length) {
      this.issue('form', `${forms.length === 1 ? '1 form needs' : `${forms.length} forms need`} a backend; submissions are disabled in the export.`, page.url, 'info');
      forms.each((_, el) => {
        const n = $(el);
        n.removeAttr('action').removeAttr('method').removeAttr('target');
        n.attr('data-sitemirror-form', 'blocked');
        n.find('button,input').each((_, b) => {
          const t = ($(b).attr('type') || (b.tagName === 'button' ? 'submit' : 'text')).toLowerCase();
          if (t === 'submit' || t === 'image') $(b).attr('type', 'button').attr('data-sitemirror-blocked', 'true').attr('title', 'Backend connection required');
        });
      });
    }

    if (!$('head').length) $('html').prepend('<head></head>');
    $('head').prepend($('<meta>').attr('http-equiv', 'Content-Security-Policy').attr('content', exportCsp(this.job.settings.scripts || 'adaptive')));
    if (!$('meta[charset]').length) $('head').prepend('<meta charset="utf-8">');
    $('html').attr('data-sitemirror-mode', this.job.settings.scripts || 'adaptive');
    // Runtime is always present: in safe mode it replaces common UI controls; in every mode
    // it prevents the isolated dashboard preview from navigating to the live source site.
    $('body').append($('<script>').attr('src', relative(from, 'assets/js/sitemirror-runtime.js')).attr('data-sitemirror-runtime', 'true'));
    return $.html();
  }
}
