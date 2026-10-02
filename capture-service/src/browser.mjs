// Self-healing, persistent 24/7 Chromium supervisor for SiteMirror.
//
// Maintains ONE warm Chromium process across the entire server lifecycle.
// Individual jobs only create/destroy isolated browser contexts without terminating the process.

import { existsSync, mkdirSync, accessSync, writeFileSync, chmodSync, readdirSync, unlinkSync, statSync, constants } from 'node:fs';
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
];

const BASE_ARGS = [
  '--disable-dev-shm-usage',
  '--disable-background-networking',
  '--disable-quic',
  '--force-webrtc-ip-handling-policy=disable_non_proxied_udp',
  '--disable-gpu',
  '--no-first-run',
  '--mute-audio',
  '--no-default-browser-check',
  '--disable-setuid-sandbox',
  '--no-sandbox',
  '--disable-extensions',
  '--disable-software-rasterizer',
];

const sandboxMode = () => String(process.env.CHROMIUM_SANDBOX || 'auto').toLowerCase();

function executable(file) {
  try {
    accessSync(file, constants.X_OK);
    return true;
  } catch {
    return false;
  }
}

function ensureExecutablePermissions(filePath) {
  if (process.platform === 'win32') return;
  try {
    chmodSync(filePath, 0o755);
  } catch {
    // best-effort
  }
}

function chmodRecursive(dir) {
  if (process.platform === 'win32' || !existsSync(dir)) return;
  try {
    ensureExecutablePermissions(dir);
    for (const item of readdirSync(dir)) {
      const full = path.join(dir, item);
      try {
        const st = statSync(full);
        if (st.isDirectory()) chmodRecursive(full);
        else ensureExecutablePermissions(full);
      } catch { /* ignore */ }
    }
  } catch { /* ignore */ }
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

/** Cleans orphan locks / temp sockets from previous crashes or sudden host reboots. */
export function cleanStaleBrowserResources() {
  try {
    const target = path.join(dataDir(), '.chromium');
    if (!existsSync(target)) return;
    const entries = readdirSync(target);
    for (const name of entries) {
      if (name.endsWith('.lock') || name.startsWith('.org.chromium.Chromium.')) {
        try { unlinkSync(path.join(target, name)); } catch { /* ignore */ }
      }
    }
  } catch {
    // non-fatal
  }
}

async function sparticuzCandidate() {
  const { default: Chromium, inflate } = await import('@sparticuz/chromium');
  const bin = sparticuzBin();
  if (!bin) throw new Error('Bundled Chromium files are missing from node_modules/@sparticuz/chromium/bin.');

  const target = path.join(dataDir(), '.chromium');
  mkdirSync(target, { recursive: true });
  Chromium.setGraphicsMode = false;

  // Unpack chromium binary and all bundled resources into persistent DATA_DIR/.chromium
  const executablePath = await withTmp(target, () => Chromium.executablePath(bin));
  ensureExecutablePermissions(executablePath);

  // Inflate all supporting packages (libraries, fonts, swiftshader)
  const libDirs = [
    path.join(target, 'al2023', 'lib'),
    path.join(target, 'al2023'),
    path.join(target, 'lib'),
    target,
  ];

  try {
    const al2023Tar = path.join(bin, 'al2023.tar.br');
    if (existsSync(al2023Tar)) {
      const extractedAl2023 = await withTmp(target, () => inflate(al2023Tar));
      libDirs.unshift(path.join(extractedAl2023, 'lib'), extractedAl2023);
    }
  } catch { /* non-fatal if already unpacked */ }

  try {
    const swiftTar = path.join(bin, 'swiftshader.tar.br');
    if (existsSync(swiftTar)) {
      const extractedSwift = await withTmp(target, () => inflate(swiftTar));
      libDirs.unshift(extractedSwift);
    }
  } catch { /* non-fatal */ }

  try {
    const fontsTar = path.join(bin, 'fonts.tar.br');
    if (existsSync(fontsTar)) {
      await withTmp(target, () => inflate(fontsTar));
    }
  } catch { /* non-fatal */ }

  // Set executable permissions recursively on the entire .chromium directory
  chmodRecursive(target);

  // Configure persistent fonts.conf
  const home = process.env.HOME || '';
  const dirs = [
    path.join(target, 'fonts'),
    path.join(dataDir(), 'fonts'),
    '/usr/share/fonts',
    '/usr/local/share/fonts',
    home && path.join(home, '.fonts'),
    home && path.join(home, '.local/share/fonts'),
  ].filter(Boolean);

  const esc = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
  mkdirSync(path.join(target, 'fonts'), { recursive: true });
  mkdirSync(path.join(target, 'fonts-cache'), { recursive: true });
  writeFileSync(
    path.join(target, 'fonts', 'fonts.conf'),
    `<?xml version="1.0"?>\n<!DOCTYPE fontconfig SYSTEM "fonts.dtd">\n<fontconfig>\n${dirs.map(d => `  <dir>${esc(d)}</dir>`).join('\n')}\n  <cachedir>${esc(path.join(target, 'fonts-cache'))}</cachedir>\n</fontconfig>\n`
  );

  const ldLibraryPath = [...new Set([...libDirs, process.env.LD_LIBRARY_PATH].filter(Boolean))].join(':');

  // Set LD_LIBRARY_PATH directly on process.env
  process.env.LD_LIBRARY_PATH = ldLibraryPath;

  const initialEnv = {
    FONTCONFIG_PATH: path.join(target, 'fonts'),
    LD_LIBRARY_PATH: ldLibraryPath,
  };

  const sparticuzArgs = Chromium.args.filter(a => !a.startsWith('--headless'));

  const args = [
    ...new Set([
      ...sparticuzArgs,
      ...BASE_ARGS,
      '--single-process',
      '--no-zygote',
      '--no-sandbox',
      '--disable-setuid-sandbox',
      '--disable-dev-shm-usage',
      '--disable-gpu',
    ]),
  ];

  return {
    source: 'Bundled Chromium (@sparticuz/chromium)',
    executablePath,
    args,
    env: initialEnv,
    forceNoSandbox: true,
  };
}

async function candidates() {
  const list = [];
  if (process.env.CHROMIUM_EXECUTABLE_PATH) {
    list.push({ source: 'CHROMIUM_EXECUTABLE_PATH', executablePath: process.env.CHROMIUM_EXECUTABLE_PATH, args: [] });
  }
  try {
    const managed = chromium.executablePath();
    if (managed && existsSync(managed)) {
      list.push({ source: 'Playwright managed Chromium', executablePath: managed, args: [] });
    }
  } catch { /* not installed */ }

  for (const p of SYSTEM_PATHS) {
    if (existsSync(/*turbopackIgnore: true*/ p) && executable(p)) {
      list.push({ source: `System browser (${p})`, executablePath: p, args: [] });
    }
  }

  if (process.platform === 'linux' && process.env.SITEMIRROR_DISABLE_BUNDLED_CHROMIUM !== 'true') {
    list.push({ source: 'Bundled Chromium (@sparticuz/chromium)', lazy: sparticuzCandidate });
  }
  return list;
}

async function tryLaunch(c, sandbox, extraEnv = {}) {
  const env = {
    PATH: process.env.PATH,
    HOME: process.env.HOME || dataDir(),
    TMPDIR: path.join(dataDir(), '.chromium'),
    ...(c.env || {}),
    ...extraEnv,
  };

  const args = [...new Set([...BASE_ARGS, ...(c.args || []), ...(sandbox ? [] : ['--no-sandbox', '--disable-setuid-sandbox'])])];

  const browser = await chromium.launch({
    headless: true,
    executablePath: c.executablePath,
    chromiumSandbox: sandbox,
    env,
    timeout: 45000,
    args,
  });

  return { browser, env };
}

/** Launch attempts for one candidate, with automatic fallback flags. */
async function launchCandidate(c) {
  const mode = sandboxMode();
  const sandboxOptions = c.forceNoSandbox ? [false] : mode === 'true' ? [true] : mode === 'false' ? [false] : [true, false];
  let lastError;

  for (const sandbox of sandboxOptions) {
    // Strategy 1: Standard launch with configured args
    try {
      const { browser, env } = await tryLaunch(c, sandbox);
      return { browser, sandbox, env };
    } catch (e) {
      lastError = e;
    }

    // Strategy 2: Without single-process / no-zygote (some host kernels require multi-process)
    if (c.args && (c.args.includes('--single-process') || c.args.includes('--no-zygote'))) {
      try {
        const fallbackCandidate = {
          ...c,
          args: c.args.filter(a => a !== '--single-process' && a !== '--no-zygote'),
        };
        const { browser, env } = await tryLaunch(fallbackCandidate, sandbox);
        c.args = fallbackCandidate.args;
        return { browser, sandbox, env };
      } catch (e2) {
        lastError = e2;
      }
    }

    // Strategy 3: Minimal essential arguments
    try {
      const minimalCandidate = {
        ...c,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage', '--disable-gpu'],
      };
      const { browser, env } = await tryLaunch(minimalCandidate, sandbox);
      c.args = minimalCandidate.args;
      return { browser, sandbox, env };
    } catch (e3) {
      lastError = e3;
    }
  }
  throw lastError;
}

const firstLine = e => String(e?.message || e).split('\n').filter(l => l.trim() && !/^=+/.test(l.trim())).slice(0, 3).join(' ').slice(0, 400);

/**
 * Launch a browser process. Returns the browser plus info about how it started.
 */
export async function launchBrowser() {
  cleanStaleBrowserResources();
  const state = (shared.browser ??= { resolved: null, attempts: [] });

  if (state.resolved) {
    try {
      const { browser } = await launchCandidate(state.resolved.candidate);
      return { browser, info: state.resolved.info };
    } catch {
      state.resolved = null; // environment changed or recovered; rediscover
    }
  }

  const attempts = [];
  for (let c of await candidates()) {
    const started = Date.now();
    try {
      if (c.lazy) c = await c.lazy();
      const { browser, sandbox } = await launchCandidate(c);
      const info = {
        source: c.source,
        executablePath: c.executablePath,
        version: browser.version(),
        sandbox,
        launchMs: Date.now() - started,
      };
      state.resolved = { candidate: c, info };
      state.attempts = attempts;
      if (!sandbox) {
        console.warn(`[SiteMirror] Chromium running in 24/7 warm supervisor mode (${c.source}).`);
      }
      return { browser, info };
    } catch (e) {
      attempts.push({ source: c.source, error: firstLine(e) });
    }
  }

  state.attempts = attempts;
  const detail = attempts.map(a => `${a.source}: ${a.error}`).join(' | ');
  throw new Error(`No usable Chromium browser could be started on this server. ${detail || 'No candidates found.'}`);
}

/**
 * Returns the process-wide warm Chromium supervisor instance.
 * Automatically recovers and restarts if disconnected or killed.
 */
export async function getWarmBrowser() {
  if (shared.warmBrowser?.browser?.isConnected?.()) {
    return shared.warmBrowser;
  }

  if (shared.warmBrowserPromise) {
    return await shared.warmBrowserPromise;
  }

  shared.warmBrowserPromise = (async () => {
    try {
      const { browser, info } = await launchBrowser();
      const warm = { browser, info };
      shared.warmBrowser = warm;

      browser.on('disconnected', () => {
        if (shared.warmBrowser?.browser === browser) {
          shared.warmBrowser = null;
        }
        cleanStaleBrowserResources();
      });

      return warm;
    } finally {
      shared.warmBrowserPromise = null;
    }
  })();

  return await shared.warmBrowserPromise;
}

/** Background self-healing pre-warm check. Runs on app boot & worker tick. */
export async function ensureWarmBrowser() {
  try {
    const warm = await getWarmBrowser();
    return warm.info;
  } catch (e) {
    console.warn('[SiteMirror] Chromium warm supervisor check:', firstLine(e));
    return null;
  }
}

/** Diagnostics: uses an isolated context on the warm browser and keeps it running. */
export async function testBrowser() {
  const started = Date.now();
  try {
    const { browser, info } = await getWarmBrowser();
    const context = await browser.newContext();
    try {
      const page = await context.newPage();
      await page.setContent('<h1>ok</h1>');
      const ok = (await page.textContent('h1')) === 'ok';
      return { ok, ...info, totalMs: Date.now() - started, attempts: shared.browser?.attempts || [] };
    } finally {
      await context.close().catch(() => {});
    }
  } catch (e) {
    return { ok: false, error: firstLine(e), totalMs: Date.now() - started, attempts: shared.browser?.attempts || [] };
  }
}

export function browserStatus() {
  return shared.warmBrowser?.info || shared.browser?.resolved?.info || null;
}
