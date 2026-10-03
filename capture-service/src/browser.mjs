// Persistent Chromium supervisor for SiteMirror.
//
// Hostinger Web Apps already supervises the Node.js server process. SiteMirror therefore
// keeps ONE warm Chromium child attached to that server process instead of launching and
// closing a browser for every capture. If Chromium crashes, the supervisor relaunches it;
// if Hostinger restarts the Node app, instrumentation.ts pre-warms a fresh browser again.
//
// Browser resolution order:
//   1. CHROMIUM_EXECUTABLE_PATH (explicit override)
//   2. Playwright-managed Chromium
//   3. System Chrome / Chromium
//   4. @sparticuz/chromium extracted into DATA_DIR/.chromium
import { existsSync, mkdirSync, accessSync, writeFileSync, rmSync, chmodSync, readdirSync, constants } from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { spawnSync } from 'node:child_process';
import { dataDir, shared } from './config.mjs';

const SYSTEM_PATHS = ['/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/snap/bin/chromium'];
const BASE_ARGS = ['--disable-dev-shm-usage', '--disable-background-networking', '--disable-quic', '--force-webrtc-ip-handling-policy=disable_non_proxied_udp', '--disable-gpu', '--no-first-run', '--mute-audio'];
const DEFAULT_HEALTH_MS = 15000;
const DEFAULT_PREWARM_DELAY_MS = 1200;
const DEFAULT_ACTIVE_PROBE_MS = 60000;
const MAX_RESTART_DELAY_MS = 30000;

const sandboxMode = () => String(process.env.CHROMIUM_SANDBOX || 'auto').toLowerCase(); // true | false | auto
const keepAliveEnabled = () => String(process.env.CHROMIUM_KEEPALIVE || 'true').toLowerCase() !== 'false';
const clampMs = (value, fallback, min, max) => {
  const n = Number(value);
  return Number.isFinite(n) ? Math.max(min, Math.min(max, Math.floor(n))) : fallback;
};

let chromiumPromise;
async function playwrightChromium() {
  chromiumPromise ||= import('playwright').then(m => m.chromium);
  return chromiumPromise;
}

function browserState() {
  const state = (shared.browser ??= {});
  state.resolved ??= null;
  state.attempts ??= [];
  state.instance ??= null;
  state.launchPromise ??= null;
  state.supervisor ??= false;
  state.supervisorTimer ??= null;
  state.restartTimer ??= null;
  state.probePromise ??= null;
  state.lastProbeAt ??= null;
  state.lastProbeOkAt ??= null;
  state.probeFailures ??= 0;
  state.nextRestartAt ??= null;
  state.totalRestarts ??= 0;
  state.consecutiveFailures ??= 0;
  state.lastError ??= null;
  state.lastStartedAt ??= null;
  state.lastDisconnectedAt ??= null;
  state.lastRestartReason ??= null;
  state.intentionalClose ??= null;
  state.stopping ??= false;
  return state;
}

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

/** Run `fn` with os.tmpdir() effectively pointing at `dir` for @sparticuz extraction. */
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

function bundledTarget() {
  return path.join(dataDir(), '.chromium');
}

function resetBundledExtraction() {
  const target = bundledTarget();
  // DATA_DIR/fonts is intentionally outside this folder and is never removed.
  rmSync(target, { recursive: true, force: true });
  mkdirSync(target, { recursive: true });
  console.warn('[SiteMirror] Re-extracting bundled Chromium after a failed launch.');
}

async function sparticuzCandidate({ fresh = false, targetDir = bundledTarget() } = {}) {
  // Ensure @sparticuz/chromium activates its Amazon Linux 2023 shared library handling
  process.env.AWS_EXECUTION_ENV ||= 'AWS_Lambda_nodejs22.x';
  const { default: Chromium, inflate } = await import('@sparticuz/chromium');
  const bin = sparticuzBin();
  if (!bin) throw new Error('Bundled Chromium files are missing from node_modules/@sparticuz/chromium/bin.');
  const target = targetDir;
  if (fresh || !existsSync(path.join(target, 'al2023')) || !existsSync(path.join(target, 'chromium'))) {
    try {
      rmSync(target, { recursive: true, force: true });
    } catch { /* ignore rm errors */ }
  }
  mkdirSync(target, { recursive: true });
  Chromium.setGraphicsMode = false;
  const executablePath = await withTmp(target, () => Chromium.executablePath(bin));

  // Extract all bundled library archives into target
  const tarFiles = ['al2023.tar.br', 'al2.tar.br', 'aws.tar.br', 'fonts.tar.br', 'swiftshader.tar.br'];
  for (const tf of tarFiles) {
    const full = path.join(bin, tf);
    if (existsSync(full)) {
      try {
        await withTmp(target, () => inflate(full));
      } catch (err) {
        console.warn(`[SiteMirror] Failed to inflate ${tf}:`, err?.message || err);
      }
    }
  }

  // Ensure executable permissions (0o755) on chromium binary and unpacked shared libraries
  try {
    chmodSync(executablePath, 0o755);
    const libFolder = path.join(target, 'al2023', 'lib');
    if (existsSync(libFolder)) {
      for (const f of readdirSync(libFolder)) {
        try { chmodSync(path.join(libFolder, f), 0o755); } catch {}
      }
    }
    const swiftFolder = path.join(target, 'swiftshader');
    if (existsSync(swiftFolder)) {
      for (const f of readdirSync(swiftFolder)) {
        try { chmodSync(path.join(swiftFolder, f), 0o755); } catch {}
      }
    }
  } catch (err) {
    console.warn('[SiteMirror] Failed to chmod executable:', err?.message || err);
  }

  // The bundled fonts.conf hard-codes /tmp/fonts. Point fontconfig at the persistent
  // extraction directory, normal system fonts and DATA_DIR/fonts for user-supplied fonts.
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
  writeFileSync(
    path.join(target, 'fonts', 'fonts.conf'),
    `<?xml version="1.0"?>\n<!DOCTYPE fontconfig SYSTEM "fonts.dtd">\n<fontconfig>\n${dirs.map(d => `  <dir>${esc(d)}</dir>`).join('\n')}\n  <cachedir>${esc(path.join(target, 'fonts-cache'))}</cachedir>\n</fontconfig>\n`
  );

  const ldDirs = [
    path.join(target, 'al2023', 'lib'),
    path.join(target, 'al2023'),
    path.join(target, 'lib'),
    path.join(target, 'swiftshader'),
    process.env.LD_LIBRARY_PATH,
  ].filter(Boolean);
  const ldLibraryPath = [...new Set(ldDirs)].join(':');
  process.env.LD_LIBRARY_PATH = ldLibraryPath;

  const bundledLibs = async () => path.join(target, 'al2023', 'lib');
  const args = [
    ...Chromium.args.filter(a => !a.startsWith('--headless')),
    '--no-sandbox',
    '--disable-setuid-sandbox',
    '--disable-dev-shm-usage',
    '--disable-gpu',
    '--no-zygote',
    '--single-process',
    '--disable-software-rasterizer',
  ];
  const env = {
    FONTCONFIG_PATH: path.join(target, 'fonts'),
    LD_LIBRARY_PATH: ldLibraryPath,
  };
  return { source: 'Bundled Chromium (@sparticuz/chromium)', executablePath, args, env, bundledLibs, forceNoSandbox: true, bundled: true };
}

let installRunning = false;
async function ensurePlaywrightChromiumInstalled() {
  if (installRunning) return null;
  installRunning = true;
  try {
    process.env.PLAYWRIGHT_BROWSERS_PATH ||= path.join(dataDir(), '.browsers');
    mkdirSync(process.env.PLAYWRIGHT_BROWSERS_PATH, { recursive: true });
    const chromium = await playwrightChromium();
    let managed;
    try { managed = chromium.executablePath(); } catch {}
    if (managed && existsSync(managed) && executable(managed)) return managed;

    console.log('[SiteMirror] Installing Playwright Chromium browser to persistent storage...');
    const res = spawnSync('npx', ['playwright', 'install', 'chromium'], {
      env: { ...process.env, PLAYWRIGHT_BROWSERS_PATH: process.env.PLAYWRIGHT_BROWSERS_PATH },
      timeout: 180000,
      encoding: 'utf8',
    });
    if (res.status === 0) {
      console.log('[SiteMirror] Playwright Chromium installed successfully.');
      try { managed = chromium.executablePath(); } catch {}
      if (managed && existsSync(managed)) return managed;
    }
  } catch (err) {
    console.warn('[SiteMirror] Playwright auto-install failed:', err?.message || err);
  } finally {
    installRunning = false;
  }
  return null;
}

async function candidates() {
  const list = [];
  if (process.env.CHROMIUM_EXECUTABLE_PATH) list.push({ source: 'CHROMIUM_EXECUTABLE_PATH', executablePath: process.env.CHROMIUM_EXECUTABLE_PATH, args: [] });
  try {
    const chromium = await playwrightChromium();
    const managed = chromium.executablePath();
    if (managed && existsSync(managed) && executable(managed)) list.push({ source: 'Playwright managed Chromium', executablePath: managed, args: [] });
  } catch { /* not installed */ }
  for (const p of SYSTEM_PATHS) if (existsSync(/*turbopackIgnore: true*/ p) && executable(p)) list.push({ source: `System browser (${p})`, executablePath: p, args: [] });
  if (process.platform === 'linux' && process.env.SITEMIRROR_DISABLE_BUNDLED_CHROMIUM !== 'true') {
    list.push({ source: 'Bundled Chromium (@sparticuz/chromium)', lazy: () => sparticuzCandidate({ targetDir: bundledTarget() }) });
  }
  list.push({
    source: 'Playwright auto-installed Chromium',
    lazy: async () => {
      const p = await ensurePlaywrightChromiumInstalled();
      if (!p) throw new Error('Playwright Chromium installation was not completed.');
      return { source: 'Playwright managed Chromium', executablePath: p, args: [] };
    },
  });
  return list;
}

async function tryLaunch(c, sandbox, extraEnv = {}) {
  const tmpDir = path.join(dataDir(), '.tmp');
  mkdirSync(tmpDir, { recursive: true });
  const env = {
    ...process.env,
    HOME: process.env.HOME || dataDir(),
    TMPDIR: tmpDir,
    ...(c.env || {}),
    ...extraEnv,
  };
  const chromium = await playwrightChromium();
  const browser = await chromium.launch({
    headless: true,
    executablePath: c.executablePath,
    chromiumSandbox: sandbox,
    env,
    timeout: 45000,
    // Playwright's pipe transport avoids fixed debugging ports and stale-port conflicts.
    args: [...new Set([...BASE_ARGS, ...(c.args || []), ...(sandbox ? [] : ['--no-sandbox', '--disable-setuid-sandbox'])])],
  });
  return { browser, env };
}

async function launchCandidate(c) {
  const mode = sandboxMode();
  const sandboxOptions = c.forceNoSandbox ? [false] : mode === 'true' ? [true] : mode === 'false' ? [false] : [false, true];
  let lastError;
  for (const sandbox of sandboxOptions) {
    try {
      const { browser, env } = await tryLaunch(c, sandbox);
      return { browser, sandbox, env };
    } catch (e) {
      lastError = e;
      if (c.bundledLibs) {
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
      try {
        const extraArgs = ['--single-process', '--no-zygote', '--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage', '--disable-gpu'];
        const extraLib = c.bundledLibs ? await c.bundledLibs().catch(() => null) : null;
        const extraEnv = extraLib ? { LD_LIBRARY_PATH: [extraLib, process.env.LD_LIBRARY_PATH].filter(Boolean).join(':') } : {};
        const fallbackCandidate = { ...c, args: [...(c.args || []), ...extraArgs] };
        const { browser, env } = await tryLaunch(fallbackCandidate, false, extraEnv);
        c.env = { ...(c.env || {}), ...extraEnv };
        return { browser, sandbox: false, env };
      } catch (e3) {
        lastError = e3;
      }
    }
  }
  const probeErr = probeBinaryError(c.executablePath, c.env);
  if (probeErr) {
    throw new Error(`${firstLine(lastError)} [Binary check: ${probeErr}]`);
  }
  throw lastError;
}

function probeBinaryError(executablePath, env) {
  try {
    const res = spawnSync(executablePath, ['--version'], { env: { ...process.env, ...(env || {}) }, timeout: 5000, encoding: 'utf8' });
    if (res.error) return res.error.message;
    if (res.status !== 0) return (res.stderr || res.stdout || `exit code ${res.status}`).trim().slice(0, 300);
    return null;
  } catch (err) {
    return err?.message;
  }
}

const firstLine = e => String(e?.message || e).split('\n').filter(l => l.trim() && !/^=+/.test(l.trim())).slice(0, 3).join(' ').slice(0, 500);
const connected = browser => !!browser && browser.isConnected?.() !== false;


async function activeHealthProbe() {
  const state = browserState();
  if (state.probePromise) return state.probePromise;
  const browser = state.instance;
  if (!connected(browser)) return false;
  state.probePromise = (async () => {
    let context;
    let timer;
    try {
      const timeoutMs = clampMs(process.env.CHROMIUM_PROBE_TIMEOUT_MS, 5000, 1000, 15000);
      const probe = (async () => {
        context = await browser.newContext();
        const page = await context.newPage();
        await page.setContent('<title>SiteMirror Chromium probe</title><main>ok</main>');
        return (await page.textContent('main')) === 'ok';
      })();
      const timeout = new Promise((_, reject) => {
        timer = setTimeout(() => reject(new Error(`Chromium health probe timed out after ${timeoutMs}ms.`)), timeoutMs);
        timer.unref?.();
      });
      const ok = await Promise.race([probe, timeout]);
      if (!ok) throw new Error('Chromium health probe returned an invalid document.');
      state.lastProbeAt = Date.now();
      state.lastProbeOkAt = state.lastProbeAt;
      state.probeFailures = 0;
      return true;
    } catch (e) {
      state.lastProbeAt = Date.now();
      state.probeFailures = Number(state.probeFailures || 0) + 1;
      state.lastError = `Chromium health probe failed: ${firstLine(e)}`;
      return false;
    } finally {
      if (timer) clearTimeout(timer);
      await context?.close().catch(() => {});
      state.probePromise = null;
    }
  })();
  return state.probePromise;
}

function cancelRestartTimer(state) {
  if (state.restartTimer) clearTimeout(state.restartTimer);
  state.restartTimer = null;
  state.nextRestartAt = null;
}

function restartDelay(state) {
  const base = clampMs(process.env.CHROMIUM_RECOVERY_BASE_MS, 1000, 250, 10000);
  const cap = clampMs(process.env.CHROMIUM_RECOVERY_MAX_MS, MAX_RESTART_DELAY_MS, 1000, 120000);
  return Math.min(cap, base * Math.max(1, 2 ** Math.min(5, Math.max(0, state.consecutiveFailures - 1))));
}

function scheduleRestart(reason = 'browser disconnected') {
  const state = browserState();
  if (!state.supervisor || state.stopping || state.restartTimer || state.launchPromise || connected(state.instance)) return;
  const delay = restartDelay(state);
  state.lastRestartReason = reason;
  state.nextRestartAt = Date.now() + delay;
  state.restartTimer = setTimeout(async () => {
    state.restartTimer = null;
    state.nextRestartAt = null;
    if (!state.supervisor || state.stopping || connected(state.instance)) return;
    try {
      await ensureBrowser({ reason: 'supervisor recovery' });
    } catch {
      scheduleRestart('recovery retry');
    }
  }, delay);
  state.restartTimer.unref?.();
}

function bindBrowser(browser, info, candidate) {
  const state = browserState();
  state.instance = browser;
  state.resolved = { candidate, info };
  state.info = info;
  state.lastStartedAt = Date.now();
  state.lastError = null;
  state.consecutiveFailures = 0;
  cancelRestartTimer(state);
  browser.on('disconnected', () => {
    const intentional = state.intentionalClose === browser;
    if (state.instance === browser) state.instance = null;
    state.lastDisconnectedAt = Date.now();
    if (!intentional && !state.stopping) {
      state.lastError = 'Chromium disconnected unexpectedly.';
      state.consecutiveFailures = Math.max(1, state.consecutiveFailures + 1);
      console.error('[SiteMirror] Chromium disconnected; supervisor will recover it automatically.');
      scheduleRestart('unexpected disconnect');
    }
  });
}

async function launchResolvedCandidate(state) {
  if (!state.resolved?.candidate) return null;
  try {
    const { browser, sandbox } = await launchCandidate(state.resolved.candidate);
    const info = { ...state.resolved.info, sandbox, version: browser.version(), launchMs: 0, reusedCandidate: true };
    bindBrowser(browser, info, state.resolved.candidate);
    return { browser, info };
  } catch (e) {
    state.resolved = null;
    state.lastError = firstLine(e);
    return null;
  }
}

async function discoverAndLaunch(state) {
  const attempts = [];
  for (const raw of await candidates()) {
    const started = Date.now();
    let c = raw;
    try {
      if (c.lazy) c = await c.lazy();
      const { browser, sandbox } = await launchCandidate(c);
      const info = { source: c.source, executablePath: c.executablePath, version: browser.version(), sandbox, launchMs: Date.now() - started, transport: 'pipe' };
      state.attempts = attempts;
      bindBrowser(browser, info, c);
      if (!sandbox) console.warn(`[SiteMirror] Chromium runs without its OS sandbox (${c.source}). Request-level protections still apply; prefer a VPS/container for untrusted targets.`);
      return { browser, info };
    } catch (e) {
      attempts.push({ source: c.source || raw.source, error: firstLine(e) });
      // Persistent extraction can become stale/corrupt after a hosting restart or package
      // update. Re-extract bundled Chromium once before declaring it unusable.
      if (c.bundled || /Bundled Chromium/.test(c.source || raw.source)) {
        try {
          const fresh = await sparticuzCandidate({ fresh: true });
          const { browser, sandbox } = await launchCandidate(fresh);
          const info = { source: fresh.source, executablePath: fresh.executablePath, version: browser.version(), sandbox, launchMs: Date.now() - started, transport: 'pipe', selfHealedExtraction: true };
          state.attempts = attempts;
          bindBrowser(browser, info, fresh);
          console.warn('[SiteMirror] Bundled Chromium recovered after a clean re-extraction.');
          return { browser, info };
        } catch (e2) {
          attempts.push({ source: 'Bundled Chromium (fresh extraction)', error: firstLine(e2) });
        }
      }
    }
  }
  state.attempts = attempts;
  const detail = attempts.map(a => `${a.source}: ${a.error}`).join(' | ');
  throw new Error(`No usable Chromium browser could be started on this server. ${detail || 'No candidates found.'}`);
}

/**
 * Return the process-wide warm Chromium instance, launching it when necessary.
 * Concurrent callers share one launch promise, so jobs cannot race and spawn several browsers.
 */
export async function ensureBrowser({ reason = 'capture request' } = {}) {
  const state = browserState();
  if (state.stopping) throw new Error('Chromium supervisor is stopping.');
  if (connected(state.instance)) return { browser: state.instance, info: state.info || state.resolved?.info, reused: true };
  if (state.launchPromise) return state.launchPromise;

  state.launchPromise = (async () => {
    try {
      const resolved = await launchResolvedCandidate(state);
      if (resolved) return { ...resolved, reused: false };
      const launched = await discoverAndLaunch(state);
      return { ...launched, reused: false };
    } catch (e) {
      state.lastError = firstLine(e);
      state.consecutiveFailures++;
      console.error(`[SiteMirror] Chromium launch failed (${reason}): ${state.lastError}`);
      scheduleRestart('launch failure');
      throw e;
    } finally {
      state.launchPromise = null;
    }
  })();
  return state.launchPromise;
}

// Backwards-compatible public name used by the capture engine.
export const launchBrowser = ensureBrowser;

/** Close a broken browser and immediately create a replacement. */
export async function restartBrowser(reason = 'manual recovery') {
  const state = browserState();
  state.totalRestarts++;
  state.lastRestartReason = reason;
  cancelRestartTimer(state);
  const old = state.instance;
  state.instance = null;
  if (old) {
    state.intentionalClose = old;
    try { await old.close(); } catch { /* already dead */ }
    finally { if (state.intentionalClose === old) state.intentionalClose = null; }
  }
  if (state.stopping) throw new Error('Chromium supervisor is stopping.');
  return ensureBrowser({ reason });
}

/** Start the persistent supervisor and pre-warm Chromium after the Node server boots. */
export function startBrowserSupervisor({ prewarm = true } = {}) {
  const state = browserState();
  if (!keepAliveEnabled()) return state;
  state.supervisor = true;
  state.stopping = false;
  if (!state.supervisorTimer) {
    const interval = clampMs(process.env.CHROMIUM_HEALTH_INTERVAL_MS, DEFAULT_HEALTH_MS, 5000, 120000);
    state.supervisorTimer = setInterval(async () => {
      if (state.stopping) return;
      if (!connected(state.instance)) {
        if (!state.launchPromise && !state.restartTimer) scheduleRestart('health check');
        return;
      }
      // isConnected() only proves the Playwright pipe is still attached. On managed hosting a
      // Chromium child can remain nominally connected but stop accepting new contexts after an
      // idle/resource event. Probe only while no capture is active, then recycle a wedged child.
      if (shared.worker?.current || state.probePromise || state.launchPromise || state.restartTimer) return;
      const every = clampMs(process.env.CHROMIUM_ACTIVE_PROBE_MS, DEFAULT_ACTIVE_PROBE_MS, 10000, 300000);
      if (state.lastProbeAt && Date.now() - state.lastProbeAt < every) return;
      const ok = await activeHealthProbe();
      if (!ok && !state.stopping && connected(state.instance)) {
        console.error(`[SiteMirror] ${state.lastError}; recycling Chromium.`);
        try { await restartBrowser('active health probe failed'); }
        catch { scheduleRestart('active health recovery retry'); }
      }
    }, interval);
    state.supervisorTimer.unref?.();
  }
  if (prewarm && !connected(state.instance) && !state.launchPromise && !state.restartTimer) {
    const delay = clampMs(process.env.CHROMIUM_PREWARM_DELAY_MS, DEFAULT_PREWARM_DELAY_MS, 0, 30000);
    state.restartTimer = setTimeout(async () => {
      state.restartTimer = null;
      state.nextRestartAt = null;
      try {
        await ensureBrowser({ reason: 'application startup prewarm' });
        console.log('[SiteMirror] Persistent Chromium is warm and ready.');
      } catch {
        scheduleRestart('startup prewarm retry');
      }
    }, delay);
    state.nextRestartAt = Date.now() + delay;
    state.restartTimer.unref?.();
  }
  return state;
}

/** Stop timers; used by the standalone capture server during graceful shutdown. */
export async function stopBrowserSupervisor({ close = true } = {}) {
  const state = browserState();
  state.stopping = true;
  state.supervisor = false;
  cancelRestartTimer(state);
  if (state.supervisorTimer) clearInterval(state.supervisorTimer);
  state.supervisorTimer = null;
  if (close && state.instance) {
    const old = state.instance;
    state.instance = null;
    state.intentionalClose = old;
    try { await old.close(); } catch { /* ignore */ }
    finally { state.intentionalClose = null; }
  }
}

/** Diagnostics: use the persistent browser and test a fresh isolated context. */
export async function testBrowser() {
  const started = Date.now();
  let recovered = false;
  for (let pass = 0; pass < 2; pass++) {
    let context;
    try {
      const { browser, info, reused } = await ensureBrowser({ reason: pass ? 'diagnostic recovery' : 'diagnostic test' });
      context = await browser.newContext();
      const page = await context.newPage();
      await page.setContent('<h1>ok</h1>');
      const ok = (await page.textContent('h1')) === 'ok';
      return { ok, ...info, totalMs: Date.now() - started, reused, recovered, persistent: keepAliveEnabled(), connected: true, attempts: browserState().attempts || [] };
    } catch (e) {
      if (pass === 0) {
        recovered = true;
        try { await restartBrowser('browser diagnostic failed'); } catch { /* second pass reports */ }
        continue;
      }
      const state = browserState();
      return { ok: false, error: firstLine(e), totalMs: Date.now() - started, persistent: keepAliveEnabled(), connected: false, attempts: state.attempts || [] };
    } finally {
      await context?.close().catch(() => {});
    }
  }
}

export function browserStatus() {
  const state = browserState();
  const info = state.info || state.resolved?.info;
  if (!info && !state.lastError && !state.launchPromise && !state.supervisor) return null;
  return {
    ...(info || {}),
    connected: connected(state.instance),
    persistent: keepAliveEnabled(),
    supervising: !!state.supervisor,
    launching: !!state.launchPromise,
    totalRestarts: state.totalRestarts || 0,
    consecutiveFailures: state.consecutiveFailures || 0,
    lastError: state.lastError || null,
    lastStartedAt: state.lastStartedAt || null,
    lastDisconnectedAt: state.lastDisconnectedAt || null,
    lastRestartReason: state.lastRestartReason || null,
    nextRestartAt: state.nextRestartAt || null,
    lastProbeAt: state.lastProbeAt || null,
    lastProbeOkAt: state.lastProbeOkAt || null,
    probeFailures: state.probeFailures || 0,
    probing: !!state.probePromise,
    transport: info?.transport || 'pipe',
  };
}

export function isBrowserCrashError(error) {
  return /Target page, context or browser has been closed|browser has been closed|Browser closed|Browser disconnected|TargetClosedError|Connection closed|Protocol error.*closed|browserType\.launch: Target page/i.test(String(error?.message || error));
}
