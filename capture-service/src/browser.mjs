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
//   4. @sparticuz/chromium with noexec-aware persistent -> tmp extraction fallback
import { existsSync, mkdirSync, accessSync, writeFileSync, rmSync, chmodSync, unlinkSync, constants } from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { dataDir, shared } from './config.mjs';

const SYSTEM_PATHS = ['/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/snap/bin/chromium'];
const BASE_ARGS = ['--disable-dev-shm-usage', '--disable-background-networking', '--disable-quic', '--force-webrtc-ip-handling-policy=disable_non_proxied_udp', '--disable-gpu', '--no-first-run', '--mute-audio'];
// Keep the process-model flags shipped by @sparticuz/chromium. In restricted managed
// hosting, --single-process and --no-zygote are often the difference between a usable
// headless shell and an immediate TargetClosed launch failure. Only strip flags that
// deliberately disable browser security boundaries; SiteMirror does not need them.
const UNSAFE_VENDOR_ARGS = new Set(['--allow-running-insecure-content', '--disable-web-security', '--disable-site-isolation-trials']);
const DEFAULT_HEALTH_MS = 15000;
const DEFAULT_PREWARM_DELAY_MS = 1200;
const DEFAULT_ACTIVE_PROBE_MS = 60000;
const MAX_RESTART_DELAY_MS = 30000;
const BUNDLED_CHROMIUM_CACHE_KEY = 'sparticuz-153.0.0';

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
  state.candidateRotations ??= 0;
  state.keeperContext ??= null;
  state.keeperPage ??= null;
  state.execRoots ??= [];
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

function persistentBundledTarget() {
  return path.join(dataDir(), '.chromium', BUNDLED_CHROMIUM_CACHE_KEY);
}

function temporaryBundledTarget() {
  const base = process.env.CHROMIUM_TMP_DIR || (process.platform === 'linux' ? '/tmp' : (os.tmpdir() || '/tmp'));
  return path.join(path.resolve(base), `sitemirror-chromium-${BUNDLED_CHROMIUM_CACHE_KEY}`);
}

function homeBundledTarget() {
  const home = process.env.HOME;
  return home ? path.join(path.resolve(home), '.cache', 'sitemirror', 'chromium', BUNDLED_CHROMIUM_CACHE_KEY) : null;
}

function projectBundledTarget() {
  return path.join(process.cwd(), '.sitemirror-runtime', 'chromium', BUNDLED_CHROMIUM_CACHE_KEY);
}

function explicitBundledTarget() {
  const value = String(process.env.CHROMIUM_RUNTIME_DIR || '').trim();
  return value ? path.resolve(value) : null;
}

function uniqueTargets(items) {
  const seen = new Set();
  return items.filter(item => {
    if (!item?.target) return false;
    const key = path.resolve(item.target);
    if (seen.has(key)) return false;
    seen.add(key);
    item.target = key;
    return true;
  });
}

/**
 * Verify that a directory is not mounted `noexec` before spending time inflating Chromium.
 * Hostinger can allow normal reads/writes in /tmp while rejecting execution with EACCES.
 * A tiny shell script catches that case deterministically and lets SiteMirror rotate to a
 * project/home-backed executable root instead of retrying the same unusable /tmp path.
 */
function executionRootProbe(target) {
  mkdirSync(target, { recursive: true });
  const probe = path.join(target, `.sitemirror-exec-probe-${process.pid}-${Date.now()}.sh`);
  try {
    writeFileSync(probe, '#!/bin/sh\nexit 0\n', { mode: 0o700 });
    try { chmodSync(probe, 0o700); } catch { /* spawn below reports the real failure */ }
    const result = spawnSync(probe, [], { stdio: 'ignore', timeout: 3000, windowsHide: true });
    if (!result.error && result.status === 0) return { ok: true };
    const code = result.error?.code || '';
    const detail = [code, result.error?.message, result.stderr, result.stdout].filter(Boolean).join(' ').replace(/\s+/g, ' ').trim();
    return { ok: false, code, detail: detail || `probe exited with status ${result.status ?? 'unknown'}` };
  } catch (e) {
    return { ok: false, code: e?.code || '', detail: String(e?.message || e) };
  } finally {
    try { unlinkSync(probe); } catch { /* ignore */ }
  }
}

function bundledTargets() {
  const mode = String(process.env.CHROMIUM_BUNDLED_MODE || 'auto').toLowerCase();
  const explicit = explicitBundledTarget();
  const persistent = persistentBundledTarget();
  const home = homeBundledTarget();
  const project = projectBundledTarget();
  const temporary = temporaryBundledTarget();
  if (mode === 'persistent') return uniqueTargets([{ target: explicit || persistent, label: explicit ? 'runtime' : 'persistent' }]);
  if (mode === 'tmp' || mode === 'temporary') return uniqueTargets([{ target: temporary, label: 'tmp' }]);
  // V5.5 deliberately prefers writable persistent roots on managed hosting. /tmp remains a
  // final fallback because many serverless platforms require it, but Hostinger deployments
  // frequently expose /tmp as noexec (EACCES) even though it is writable.
  return uniqueTargets([
    explicit && { target: explicit, label: 'runtime' },
    { target: persistent, label: 'persistent' },
    home && { target: home, label: 'home-cache' },
    { target: project, label: 'project-runtime' },
    { target: temporary, label: 'tmp' },
  ]);
}

function resetBundledExtraction(target) {
  // DATA_DIR/fonts is intentionally outside this folder and is never removed.
  rmSync(target, { recursive: true, force: true });
  mkdirSync(target, { recursive: true });
  console.warn(`[SiteMirror] Re-extracting bundled Chromium in ${target} after a failed launch.`);
}

function makeFontConfig(target) {
  const home = process.env.HOME || '';
  const dirs = [
    path.join(target, 'fonts'),
    path.join(dataDir(), 'fonts'),
    '/usr/share/fonts',
    '/usr/local/share/fonts',
    home && path.join(home, '.fonts'),
    home && path.join(home, '.local/share/fonts'),
  ].filter(Boolean);
  const esc = value => value.replace(/&/g, '&amp;').replace(/</g, '&lt;');
  mkdirSync(path.join(target, 'fonts'), { recursive: true });
  writeFileSync(
    path.join(target, 'fonts', 'fonts.conf'),
    `<?xml version="1.0"?>\n<!DOCTYPE fontconfig SYSTEM "fonts.dtd">\n<fontconfig>\n${dirs.map(d => `  <dir>${esc(d)}</dir>`).join('\n')}\n  <cachedir>${esc(path.join(target, 'fonts-cache'))}</cachedir>\n</fontconfig>\n`,
  );
  return path.join(target, 'fonts');
}

async function sparticuzCandidate({ fresh = false, target, label = 'auto' } = {}) {
  const { default: Chromium, inflate } = await import('@sparticuz/chromium');
  const bin = sparticuzBin();
  if (!bin) throw new Error('Bundled Chromium files are missing from node_modules/@sparticuz/chromium/bin.');
  target ||= persistentBundledTarget();
  if (fresh) resetBundledExtraction(target);
  mkdirSync(target, { recursive: true });
  const rootProbe = executionRootProbe(target);
  if (!rootProbe.ok) {
    const error = new Error(`Chromium execution root is not executable (${target}): ${rootProbe.detail}. The filesystem may be mounted noexec.`);
    error.code = rootProbe.code === 'EACCES' ? 'SITEMIRROR_NOEXEC_ROOT' : 'SITEMIRROR_EXEC_ROOT_FAILED';
    throw error;
  }
  Chromium.setGraphicsMode = false;
  const executablePath = await withTmp(target, () => Chromium.executablePath(bin));
  try { chmodSync(executablePath, 0o755); } catch { /* access check below decides whether this matters */ }
  try { accessSync(executablePath, constants.X_OK); } catch (e) {
    const error = new Error(`Chromium binary is not executable at ${executablePath}: ${e?.message || e}`);
    error.code = e?.code === 'EACCES' ? 'SITEMIRROR_NOEXEC_ROOT' : e?.code;
    throw error;
  }
  const fontConfig = makeFontConfig(target);

  // The package ships Amazon-Linux compatibility libraries. Generic managed hosts may not
  // expose libnss/libnspr/etc. at all, while Playwright can mask that stderr behind a
  // TargetClosedError. Extract the pack now, but only inject it into LD_LIBRARY_PATH on the
  // second launch profile so a host's native libraries remain preferred when they work.
  let compatLibDir = null;
  const alPack = path.join(bin, 'al2023.tar.br');
  if (existsSync(alPack)) {
    try {
      compatLibDir = path.join(await withTmp(target, () => inflate(alPack)), 'lib');
      if (!existsSync(compatLibDir)) compatLibDir = null;
    } catch {
      compatLibDir = null;
    }
  }

  const args = Chromium.args.filter(arg => !UNSAFE_VENDOR_ARGS.has(arg));
  const xdgCache = path.join(target, 'xdg-cache');
  const xdgConfig = path.join(target, 'xdg-config');
  const xdgRuntime = path.join(target, 'xdg-runtime');
  for (const dir of [xdgCache, xdgConfig, xdgRuntime]) mkdirSync(dir, { recursive: true });
  try { chmodSync(xdgRuntime, 0o700); } catch { /* best effort */ }
  return {
    source: `Bundled Chromium (@sparticuz/chromium, ${label})`,
    executablePath,
    extractionRoot: target,
    extractionLabel: label,
    args,
    env: {
      FONTCONFIG_PATH: fontConfig,
      TMPDIR: target, TMP: target, TEMP: target,
      XDG_CACHE_HOME: xdgCache, XDG_CONFIG_HOME: xdgConfig, XDG_RUNTIME_DIR: xdgRuntime,
    },
    compatLibDir,
    forceNoSandbox: true,
    bundled: true,
  };
}

async function candidates() {
  const list = [];
  if (process.env.CHROMIUM_EXECUTABLE_PATH) list.push({ source: 'CHROMIUM_EXECUTABLE_PATH', executablePath: process.env.CHROMIUM_EXECUTABLE_PATH, args: [] });
  try {
    const chromium = await playwrightChromium();
    const managed = chromium.executablePath();
    if (managed && existsSync(managed)) list.push({ source: 'Playwright managed Chromium', executablePath: managed, args: [] });
  } catch { /* not installed */ }
  for (const p of SYSTEM_PATHS) if (existsSync(/*turbopackIgnore: true*/ p) && executable(p)) list.push({ source: `System browser (${p})`, executablePath: p, args: [] });
  if (process.platform === 'linux' && process.env.SITEMIRROR_DISABLE_BUNDLED_CHROMIUM !== 'true') {
    const roots = bundledTargets();
    browserState().execRoots = roots.map(({ target, label }) => ({ target, label }));
    for (const { target, label } of roots) {
      list.push({ source: `Bundled Chromium (@sparticuz/chromium, ${label})`, target, label, lazy: () => sparticuzCandidate({ target, label }) });
    }
  }
  return list;
}

function mergedEnv(c, extraEnv = {}) {
  const env = {
    ...process.env,
    ...(c.env || {}),
    ...extraEnv,
    HOME: process.env.HOME || dataDir(),
  };
  env.TMPDIR ||= process.env.TMPDIR || os.tmpdir() || '/tmp';
  env.TMP ||= env.TMPDIR;
  env.TEMP ||= env.TMPDIR;
  // child_process env values must be strings. Remove inherited undefined values defensively.
  return Object.fromEntries(Object.entries(env).filter(([, value]) => value !== undefined && value !== null).map(([key, value]) => [key, String(value)]));
}

function executablePreflight(c, env) {
  if (!c.bundled || c.preflightOk) return null;
  try { chmodSync(c.executablePath, 0o755); } catch { /* spawn result below is more useful */ }
  try { accessSync(c.executablePath, constants.X_OK); } catch (e) {
    return `Executable permission check failed for ${c.executablePath}: ${e?.code || ''} ${e?.message || e}. The extraction filesystem may be mounted noexec.`;
  }
  const result = spawnSync(c.executablePath, ['--no-sandbox', '--version'], {
    env,
    encoding: 'utf8',
    timeout: 8000,
    windowsHide: true,
  });
  if (!result.error && result.status === 0) {
    c.preflightOk = true;
    return null;
  }
  const detail = [result.error?.message, result.stderr, result.stdout].filter(Boolean).join(' ').replace(/\s+/g, ' ').trim();
  return detail || `Chromium executable exited with status ${result.status ?? 'unknown'}.`;
}

async function tryLaunch(c, sandbox, extraEnv = {}) {
  const env = mergedEnv(c, extraEnv);
  const preflight = executablePreflight(c, env);
  if (preflight) throw new Error(`Chromium executable preflight failed: ${preflight}`);
  const chromium = await playwrightChromium();
  const launch = () => chromium.launch({
    headless: true,
    executablePath: c.executablePath,
    chromiumSandbox: sandbox,
    env,
    timeout: 45000,
    // Playwright's pipe transport avoids fixed debugging ports and stale-port conflicts.
    // For @sparticuz/chromium, keep its serverless process-model args (notably
    // --single-process and --no-zygote) instead of stripping them.
    args: [...new Set([...BASE_ARGS, ...(c.args || []), ...(sandbox ? [] : ['--no-sandbox', '--disable-setuid-sandbox'])])],
  });
  // Playwright creates its temporary profile before the child starts. Point that creation at
  // the same executable root for bundled Chromium so a Hostinger noexec /tmp never re-enters
  // the launch path indirectly through Playwright's own temporary profile handling.
  const browser = c.bundled && c.extractionRoot ? await withTmp(c.extractionRoot, launch) : await launch();
  return { browser, env };
}

async function launchCandidate(c) {
  const mode = sandboxMode();
  const sandboxOptions = c.forceNoSandbox ? [false] : mode === 'true' ? [true] : mode === 'false' ? [false] : [true, false];
  let lastError;
  for (const sandbox of sandboxOptions) {
    const profiles = [{ name: 'native-libs', env: {} }];
    if (c.compatLibDir) {
      profiles.push({
        name: 'bundled-compat-libs',
        env: { LD_LIBRARY_PATH: [c.compatLibDir, process.env.LD_LIBRARY_PATH].filter(Boolean).join(':') },
      });
    }
    for (const profile of profiles) {
      try {
        const { browser, env } = await tryLaunch(c, sandbox, profile.env);
        c.lastLaunchProfile = profile.name;
        c.env = { ...(c.env || {}), ...profile.env };
        return { browser, sandbox, env, profile: profile.name };
      } catch (e) {
        lastError = e;
        // A preflight with native libraries can fail before Playwright sees Chromium. Retry the
        // compatibility library profile even when the error text does not expose the missing .so.
        if (profile.name === 'native-libs' && c.compatLibDir) continue;
      }
    }
  }
  throw lastError;
}

const firstLine = e => {
  const lines = String(e?.message || e).split('\n').map(line => line.trim()).filter(line => line && !/^=+$/.test(line));
  const important = lines.filter(line => /error while loading shared libraries|cannot open shared object|GLIBC|FATAL|zygote|sandbox|permission denied|operation not permitted|cannot execute|noexec|not executable|exec format|out of memory|oom|killed|sigkill|preflight failed/i.test(line));
  const generic = lines.filter(line => !/^Browser logs:?$/i.test(line) && !/^Call log:?$/i.test(line) && !/^<launching>/i.test(line));
  return [...new Set([...important, ...generic])].slice(0, 5).join(' | ').slice(0, 1400);
};
const connected = browser => !!browser && browser.isConnected?.() !== false;


async function ensureKeeperPage(browser) {
  if (!keepAliveEnabled() || !connected(browser)) return false;
  const state = browserState();
  if (state.keeperPage && !state.keeperPage.isClosed?.()) return true;
  try { await state.keeperContext?.close(); } catch { /* ignore */ }
  state.keeperContext = null;
  state.keeperPage = null;
  try {
    const context = await browser.newContext({ viewport: { width: 800, height: 600 }, serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.setContent('<title>SiteMirror warm Chromium</title><meta name="robots" content="noindex"><main>ready</main>');
    state.keeperContext = context;
    state.keeperPage = page;
    return true;
  } catch (e) {
    state.lastError = `Chromium warm-page setup failed: ${firstLine(e)}`;
    try { await state.keeperContext?.close(); } catch { /* ignore */ }
    state.keeperContext = null;
    state.keeperPage = null;
    return false;
  }
}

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
  state.keeperContext = null;
  state.keeperPage = null;
  cancelRestartTimer(state);
  browser.on('disconnected', () => {
    const intentional = state.intentionalClose === browser;
    if (state.instance === browser) state.instance = null;
    state.keeperContext = null;
    state.keeperPage = null;
    state.lastDisconnectedAt = Date.now();
    if (!intentional && !state.stopping) {
      state.lastError = 'Chromium disconnected unexpectedly.';
      state.consecutiveFailures = Math.max(1, state.consecutiveFailures + 1);
      candidate.runtimeFailures = Number(candidate.runtimeFailures || 0) + 1;
      // If the same executable can launch but dies immediately more than once, stop pinning
      // recovery to it. The next ensureBrowser() run re-discovers tmp/persistent/system
      // candidates instead of looping forever on one Hostinger-incompatible binary.
      if (candidate.runtimeFailures >= 2 && state.resolved?.candidate === candidate) {
        state.resolved = null;
        state.candidateRotations = Number(state.candidateRotations || 0) + 1;
        console.warn(`[SiteMirror] Rotating Chromium candidate after ${candidate.runtimeFailures} unexpected disconnects.`);
      }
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
    await ensureKeeperPage(browser);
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
      const info = { source: c.source, executablePath: c.executablePath, extractionRoot: c.extractionRoot || null, version: browser.version(), sandbox, launchProfile: c.lastLaunchProfile || 'default', launchMs: Date.now() - started, transport: 'pipe' };
      state.attempts = attempts;
      bindBrowser(browser, info, c);
      await ensureKeeperPage(browser);
      if (!sandbox) console.warn(`[SiteMirror] Chromium runs without its OS sandbox (${c.source}). Request-level protections still apply; prefer a VPS/container for untrusted targets.`);
      return { browser, info };
    } catch (e) {
      attempts.push({ source: c.source || raw.source, error: firstLine(e) });
      // Either extraction root can become stale/corrupt after a hosting restart or package
      // update. Re-extract the same candidate once before moving to the next strategy.
      const noexecRoot = e?.code === 'SITEMIRROR_NOEXEC_ROOT' || /mounted noexec|not executable|EACCES/i.test(String(e?.message || e));
      if ((c.bundled || /Bundled Chromium/.test(c.source || raw.source)) && !noexecRoot) {
        try {
          const fresh = await sparticuzCandidate({ fresh: true, target: c.extractionRoot || raw.target, label: c.extractionLabel || raw.label || 'fresh' });
          const { browser, sandbox } = await launchCandidate(fresh);
          const info = { source: fresh.source, executablePath: fresh.executablePath, extractionRoot: fresh.extractionRoot || null, version: browser.version(), sandbox, launchProfile: fresh.lastLaunchProfile || 'default', launchMs: Date.now() - started, transport: 'pipe', selfHealedExtraction: true };
          state.attempts = attempts;
          bindBrowser(browser, info, fresh);
          await ensureKeeperPage(browser);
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
  state.keeperContext = null;
  state.keeperPage = null;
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
    state.keeperContext = null;
    state.keeperPage = null;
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
    candidateRotations: state.candidateRotations || 0,
    probing: !!state.probePromise,
    keeperPage: !!state.keeperPage && !state.keeperPage.isClosed?.(),
    sessionModel: 'persistent-browser-ephemeral-contexts',
    executionRoots: state.execRoots || [],
    transport: info?.transport || 'pipe',
  };
}

export function isBrowserCrashError(error) {
  return /Target page, context or browser has been closed|browser has been closed|Browser closed|Browser disconnected|TargetClosedError|Connection closed|Protocol error.*closed|browserType\.launch: Target page|No usable Chromium browser|Chromium executable preflight failed|error while loading shared libraries|cannot open shared object|zygote|sandbox.*failed|spawn EACCES|mounted noexec|not executable|exec format|operation not permitted|SIGKILL|out of memory/i.test(String(error?.message || error));
}
