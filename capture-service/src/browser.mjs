// Finds a Chromium build that can actually start on this server and remembers it.
//
// Order of preference:
//   1. CHROMIUM_EXECUTABLE_PATH (explicit override)
//   2. Playwright's managed browser (`npm run browser:install`, best on a VPS)
//   3. A system Chrome/Chromium (/usr/bin/chromium, google-chrome, ...)
//   4. @sparticuz/chromium — a self-contained build shipped inside node_modules.
//      This is what makes captures possible on managed Node.js hosting
//      (e.g. Hostinger Web Apps) where you cannot apt-get browser libraries.
import { existsSync, mkdirSync, accessSync, writeFileSync, constants } from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium } from 'playwright';
import { dataDir, shared } from './config.mjs';

const SYSTEM_PATHS = [
  '/usr/bin/chromium',
  '/usr/bin/chromium-browser',
  '/usr/bin/google-chrome',
  '/usr/bin/google-chrome-stable',
  '/snap/bin/chromium',
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
  'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
];
const BASE_ARGS = ['--disable-dev-shm-usage', '--disable-background-networking', '--disable-quic', '--force-webrtc-ip-handling-policy=disable_non_proxied_udp', '--disable-gpu', '--no-first-run', '--mute-audio'];

const sandboxMode = () => String(process.env.CHROMIUM_SANDBOX || 'auto').toLowerCase(); // true | false | auto

function executable(file) {
  try {
    accessSync(file, constants.X_OK);
    return true;
  } catch {
    return false;
  }
}

function sparticuzBin() {
  const found = [];
  try {
    const entry = createRequire(path.join(process.cwd(), 'index.js')).resolve('@sparticuz/chromium');
    found.push(path.join(path.dirname(entry), '..', 'bin'));
  } catch { /* fall through */ }
  found.push(path.join(process.cwd(), 'node_modules', '@sparticuz', 'chromium', 'bin'));
  return found.find(p => existsSync(path.join(p, 'chromium.br')));
}

/** Run `fn` with os.tmpdir() pointing at `dir` (the library extracts relative to tmpdir()). */
async function withTmp(dir, fn) {
  const previous = process.env.TMPDIR;
  process.env.TMPDIR = dir;
  try {
    return await fn();
  } finally {
    if (previous === undefined) delete process.env.TMPDIR;
    else process.env.TMPDIR = previous;
  }
}

async function sparticuzCandidate() {
  const { default: Chromium, inflate } = await import('@sparticuz/chromium');
  const bin = sparticuzBin();
  if (!bin) throw new Error('Bundled Chromium files are missing from node_modules/@sparticuz/chromium/bin.');
  // Extract into DATA_DIR instead of /tmp: /tmp is often mounted noexec on shared hosting
  // and is wiped between restarts. Extraction happens once (a few seconds) and is reused.
  const target = path.join(dataDir(), '.chromium');
  mkdirSync(target, { recursive: true });
  Chromium.setGraphicsMode = false;
  const executablePath = await withTmp(target, () => Chromium.executablePath(bin));
  // The bundled fonts.conf hard-codes /tmp/fonts. With no usable font Chromium aborts
  // (SkFontMgr_FontConfigInterface "Not implemented") on the first fallback glyph, so point
  // fontconfig at the extracted fonts, any system fonts, and DATA_DIR/fonts for extras
  // (drop Noto Nastaliq / Noto Sans Arabic / CJK .ttf files there for better non-Latin fidelity).
  const home = process.env.HOME || '';
  const dirs = [path.join(target, 'fonts'), path.join(dataDir(), 'fonts'), '/usr/share/fonts', '/usr/local/share/fonts', home && path.join(home, '.fonts'), home && path.join(home, '.local/share/fonts')].filter(Boolean);
  const esc = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
  writeFileSync(path.join(target, 'fonts', 'fonts.conf'), `<?xml version="1.0"?>\n<!DOCTYPE fontconfig SYSTEM "fonts.dtd">\n<fontconfig>\n${dirs.map(d => `  <dir>${esc(d)}</dir>`).join('\n')}\n  <cachedir>${esc(path.join(target, 'fonts-cache'))}</cachedir>\n</fontconfig>\n`);
  // Bundled shared libraries (nss, atk, cups, ...) for hosts that do not ship them.
  const bundledLibs = async () => path.join(await withTmp(target, () => inflate(path.join(bin, 'al2023.tar.br'))), 'lib');
  // Drop Lambda-specific flags that weaken web security (--disable-web-security) or break
  // running several contexts in one browser (--single-process / --no-zygote).
  const args = Chromium.args.filter(a => !a.startsWith('--headless') && !['--single-process', '--no-zygote', '--disable-web-security', '--allow-running-insecure-content', '--disable-site-isolation-trials'].includes(a));
  return { source: 'Bundled Chromium (@sparticuz/chromium)', executablePath, args, env: { FONTCONFIG_PATH: path.join(target, 'fonts') }, bundledLibs, forceNoSandbox: true };
}

async function candidates() {
  const list = [];
  if (process.env.CHROMIUM_EXECUTABLE_PATH) list.push({ source: 'CHROMIUM_EXECUTABLE_PATH', executablePath: process.env.CHROMIUM_EXECUTABLE_PATH, args: [] });
  try {
    const managed = chromium.executablePath();
    if (managed && existsSync(managed)) list.push({ source: 'Playwright managed Chromium', executablePath: managed, args: [] });
  } catch { /* not installed */ }
  for (const p of SYSTEM_PATHS) if (existsSync(/*turbopackIgnore: true*/ p) && executable(p)) list.push({ source: `System browser (${p})`, executablePath: p, args: [] });
  if (process.platform === 'linux' && process.env.SITEMIRROR_DISABLE_BUNDLED_CHROMIUM !== 'true') list.push({ source: 'Bundled Chromium (@sparticuz/chromium)', lazy: sparticuzCandidate });
  return list;
}

async function tryLaunch(c, sandbox, extraEnv = {}) {
  const env = { PATH: process.env.PATH, HOME: process.env.HOME || dataDir(), TMPDIR: process.env.TMPDIR || '/tmp', ...(c.env || {}), ...extraEnv };
  const browser = await chromium.launch({
    headless: true,
    executablePath: c.executablePath,
    chromiumSandbox: sandbox,
    env,
    timeout: 45000,
    args: [...new Set([...BASE_ARGS, ...(c.args || []), ...(sandbox ? [] : ['--no-sandbox'])])],
  });
  return { browser, env };
}

/** Launch attempts for one candidate, from most to least strict. */
async function launchCandidate(c) {
  const mode = sandboxMode();
  const sandboxOptions = c.forceNoSandbox ? [false] : mode === 'true' ? [true] : mode === 'false' ? [false] : [true, false];
  let lastError;
  for (const sandbox of sandboxOptions) {
    try {
      const { browser, env } = await tryLaunch(c, sandbox);
      return { browser, sandbox, env };
    } catch (e) {
      lastError = e;
      // Missing shared libraries on the host: retry with the bundled library set.
      if (c.bundledLibs && /error while loading shared libraries|cannot open shared object/i.test(e.message)) {
        try {
          const lib = await c.bundledLibs();
          const extra = { LD_LIBRARY_PATH: [lib, process.env.LD_LIBRARY_PATH].filter(Boolean).join(':') };
          const { browser, env } = await tryLaunch(c, sandbox, extra);
          c.env = { ...(c.env || {}), ...extra };
          return { browser, sandbox, env };
        } catch (e2) {
          lastError = e2;
        }
      }
    }
  }
  throw lastError;
}

const firstLine = e => String(e?.message || e).split('\n').filter(l => l.trim() && !/^=+/.test(l.trim())).slice(0, 3).join(' ').slice(0, 400);

/**
 * Launch a browser for one job. Returns the browser plus info about how it started.
 * The working candidate is cached so later jobs skip the discovery.
 */
export async function launchBrowser() {
  const state = (shared.browser ??= { resolved: null, attempts: [] });
  if (state.resolved) {
    try {
      const { browser } = await launchCandidate(state.resolved.candidate);
      return { browser, info: state.resolved.info };
    } catch {
      state.resolved = null; // environment changed; rediscover
    }
  }
  const attempts = [];
  for (let c of await candidates()) {
    const started = Date.now();
    try {
      if (c.lazy) c = await c.lazy();
      const { browser, sandbox } = await launchCandidate(c);
      const info = { source: c.source, executablePath: c.executablePath, version: browser.version(), sandbox, launchMs: Date.now() - started };
      state.resolved = { candidate: c, info };
      state.attempts = attempts;
      if (!sandbox) console.warn(`[SiteMirror] Chromium runs without its OS sandbox (${c.source}). Request-level protections still apply; prefer a VPS/container for untrusted targets.`);
      return { browser, info };
    } catch (e) {
      attempts.push({ source: c.source, error: firstLine(e) });
    }
  }
  state.attempts = attempts;
  const detail = attempts.map(a => `${a.source}: ${a.error}`).join(' | ');
  throw new Error(`No usable Chromium browser could be started on this server. ${detail || 'No candidates found.'}`);
}

/** Diagnostics: launch, load a data: page, close. */
export async function testBrowser() {
  const started = Date.now();
  try {
    const { browser, info } = await launchBrowser();
    try {
      const page = await browser.newPage();
      await page.setContent('<h1>ok</h1>');
      const ok = (await page.textContent('h1')) === 'ok';
      return { ok, ...info, totalMs: Date.now() - started, attempts: shared.browser?.attempts || [] };
    } finally {
      await browser.close().catch(() => {});
    }
  } catch (e) {
    return { ok: false, error: firstLine(e), totalMs: Date.now() - started, attempts: shared.browser?.attempts || [] };
  }
}

export function browserStatus() {
  return shared.browser?.resolved?.info || null;
}
