// Transport-independent API. Used by:
//   - the Next.js route handlers (embedded mode — the default on Hostinger)
//   - src/server.mjs (standalone HTTP API for a separate capture server)
import fs from 'node:fs/promises';
import { statfsSync } from 'node:fs';
import path from 'node:path';
import mime from './mime.mjs';
import * as store from './store.mjs';
import { normalize, policy, unsafeRoute } from './security.mjs';
import { inside } from './paths.mjs';
import { dataDir, limits, VERSION } from './config.mjs';
import { workerInfo, heartbeatAge } from './worker-status.mjs';
import { testBrowser, browserStatus } from './browser.mjs';

export class HttpError extends Error {
  constructor(status, message) {
    super(message);
    this.status = status;
  }
}

const clamp = (x, d, min, max) => Math.max(min, Math.min(max, Number.isFinite(Number(x)) && String(x).trim() !== '' ? Math.floor(Number(x)) : d));
const VIEWPORT_ORDER = ['desktop', 'tablet', 'mobile'];
const DEFAULT_DIMENSIONS = { desktop: { width: 1440, height: 900 }, tablet: { width: 768, height: 1024 }, mobile: { width: 390, height: 844 } };
const FILES = ['frontend.zip', 'capture-report.json', 'capture-manifest.json', 'verification-results.json', 'README.md'];
const FIGMA_FILES = ['figma-package.zip', 'design.smfig', 'design.smfig.json', 'figma-import-report.json', 'figma-reimport-base.json', 'figma-plugin-offline.zip', 'figma-import-guide.md'];
const SCREENSHOT = /^[a-f0-9]{16}-(desktop|tablet|mobile)(-state-\d+)?-(source|export|diff)\.png$/;

export function settings(x = {}) {
  const vp = VIEWPORT_ORDER.filter(v => (Array.isArray(x.viewports) ? x.viewports : ['desktop', 'mobile']).includes(v));
  if (!vp.length) throw new HttpError(400, 'Select at least one viewport.');
  const list = v => (Array.isArray(v) ? v : String(v || '').split(',')).map(s => String(s).trim().slice(0, 200)).filter(Boolean).slice(0, 20);
  return {
    mode: x.mode === 'single' ? 'single' : 'multi',
    maxPages: x.mode === 'single' ? 1 : clamp(x.maxPages, 50, 1, 200),
    depth: clamp(x.depth, 2, 0, 5),
    include: list(x.include),
    exclude: list(x.exclude),
    subdomains: !!x.subdomains,
    viewports: vp,
    dimensions: Object.fromEntries(vp.map(v => [v, { width: clamp(x.dimensions?.[v]?.width, DEFAULT_DIMENSIONS[v].width, 320, 1920), height: clamp(x.dimensions?.[v]?.height, DEFAULT_DIMENSIONS[v].height, 480, 1200) }])),
    delayMs: clamp(x.delayMs, 750, 200, 5000),
    maxMinutes: clamp(x.maxMinutes, 15, 1, 60),
    maxBytes: clamp(x.maxMB ?? (x.maxBytes ? x.maxBytes / 1048576 : undefined), 150, 10, 750) * 1024 * 1024,
    scripts: ['safe', 'adaptive', 'preserve'].includes(x.scripts) ? x.scripts : 'adaptive',
    seoMode: x.seoMode === 'source' ? 'source' : 'neutralize',
    settleMs: clamp(x.settleMs, 900, 250, 4000),
  };
}

/** Public shape of a project: never exposes the lease, preview token or captured page text. */
export function present(p, previewUrl) {
  const { lease, previewToken, heartbeat, cancel, ...rest } = p;
  return {
    ...rest,
    summary: store.summarize(p),
    pages: p.pages.map(({ text, textByViewport, metricsByViewport, ...page }) => page),
    previewUrl: ['ready', 'ready_with_warnings'].includes(p.status) && previewToken ? previewUrl(p.id, previewToken) : null,
  };
}

async function diskInfo() {
  try {
    const s = statfsSync(dataDir());
    return { freeBytes: s.bavail * s.bsize, totalBytes: s.blocks * s.bsize };
  } catch {
    return null;
  }
}

async function health({ mode }) {
  await store.ready();
  const embedded = workerInfo();
  const age = embedded?.running ? Date.now() - embedded.lastBeat : await heartbeatAge();
  return {
    connected: true,
    mode,
    version: VERSION,
    workerOnline: age < limits.workerOfflineMs,
    worker: embedded ? { mode: embedded.mode, processed: embedded.processed, current: embedded.current, lastError: embedded.lastError, startedAt: embedded.startedAt } : null,
    activeJobs: store.activeCount(),
    browser: browserStatus(),
  };
}

async function diagnostics({ mode }) {
  const checks = [];
  const add = (id, label, ok, detail, level = ok ? 'ok' : 'error') => checks.push({ id, label, ok, detail, level });
  const major = Number(process.versions.node.split('.')[0]), minor = Number(process.versions.node.split('.')[1]);
  add('node', 'Node.js version', major > 22 || (major === 22 && minor >= 17), `${process.version}${major < 24 ? ' — works; Node 24 recommended' : ''}`, major > 22 || (major === 22 && minor >= 17) ? (major >= 24 ? 'ok' : 'warn') : 'error');
  try {
    await store.ready();
    add('database', 'Project database (SQLite)', true, path.join(dataDir(), 'sitemirror.sqlite'));
  } catch (e) {
    add('database', 'Project database (SQLite)', false, e.message);
  }
  try {
    const probe = path.join(dataDir(), '.write-test');
    await fs.writeFile(probe, 'ok');
    await fs.rm(probe);
    add('storage', 'Data folder is writable', true, dataDir());
  } catch (e) {
    add('storage', 'Data folder is writable', false, `${dataDir()}: ${e.message}`);
  }
  const disk = await diskInfo();
  if (disk) add('disk', 'Free disk space', disk.freeBytes > 1024 ** 3, `${(disk.freeBytes / 1024 ** 3).toFixed(1)} GB free`, disk.freeBytes > 1024 ** 3 ? 'ok' : disk.freeBytes > 300 * 1024 ** 2 ? 'warn' : 'error');
  const h = await health({ mode }).catch(() => null);
  add('worker', 'Capture worker', !!h?.workerOnline, h?.workerOnline ? (mode === 'embedded' ? 'Running inside this app' : 'Heartbeat received') : mode === 'embedded' ? 'Not running — restart the app. It starts automatically with the server.' : 'No heartbeat — start `npm run worker` on the capture server.');
  const b = browserStatus();
  const browserOk = !!b?.connected;
  const browserDetail = browserOk
    ? `${b.source} · v${b.version}${b.sandbox ? ' · OS sandbox on' : ' · without OS sandbox (normal on shared hosting)'} · persistent supervisor on · ${b.transport || 'pipe'} transport${b.lastProbeOkAt ? ' · idle probe OK' : ''}${b.totalRestarts ? ` · ${b.totalRestarts} automatic restart${b.totalRestarts === 1 ? '' : 's'}` : ''}${b.probeFailures ? ` · ${b.probeFailures} probe failure${b.probeFailures === 1 ? '' : 's'}` : ''}`
    : b?.launching
      ? 'Starting Chromium in the background…'
      : b?.lastError
        ? `Chromium is offline; automatic recovery is active. Last error: ${b.lastError}`
        : 'Chromium is pre-warming in the background. If it is not ready shortly, press “Test browser”.';
  add('browser', 'Chromium browser', browserOk, browserDetail, browserOk ? 'ok' : b?.supervising ? 'warn' : 'warn');
  add('memory', 'Server memory', true, `${Math.round(process.memoryUsage().rss / 1048576)} MB used by this process`, 'ok');
  return { checks, dataDir: dataDir(), mode, version: VERSION, node: process.version, platform: `${process.platform}/${process.arch}` };
}

function figmaSettings(input = {}, parent = null) {
  const source = input && typeof input === 'object' ? input : {};
  const pick = (value, allowed, fallback) => allowed.includes(String(value || '').toUpperCase()) ? String(value).toUpperCase() : fallback;
  return {
    fidelityProfile: pick(source.fidelityProfile, ['EDITABLE_FIRST','BALANCED','PIXEL_FIRST'], parent?.fidelityProfile || 'BALANCED'),
    components: pick(source.components, ['OFF','SUGGESTED','AGGRESSIVE'], parent?.components || 'SUGGESTED'),
    tokens: pick(source.tokens, ['OFF','CSS_ONLY','CSS_AND_INFERRED'], parent?.tokens || 'CSS_AND_INFERRED'),
    interactions: pick(source.interactions, ['OFF','LINKS','SAFE'], parent?.interactions || 'SAFE'),
    motion: pick(source.motion, ['OFF','SAFE'], parent?.motion || 'SAFE'),
  };
}

function parseName(id) {
  if (!/^[a-f0-9-]{36}$/.test(String(id))) throw new HttpError(404, 'Project not found.');
  const p = store.get(id);
  if (!p) throw new HttpError(404, 'Project not found.');
  return p;
}

/**
 * Handle one API call. `route` is the path after /api/ (e.g. "projects/<id>/retry").
 * Returns {status, json} or {status, file:{path, type, disposition, size, name}}.
 */
export async function handle({ method, route, query = new URLSearchParams(), body = {}, mode = 'embedded', previewUrl }) {
  await store.ready();
  const parts = route.split('/').filter(Boolean);
  const ok = (json, status = 200) => ({ status, json });

  if (parts[0] === 'health' && method === 'GET') return ok(await health({ mode }));
  if (parts[0] === 'diagnostics') {
    if (method === 'GET') return ok(await diagnostics({ mode }));
    if (method === 'POST' && parts[1] === 'browser') return ok(await testBrowser());
  }
  if (parts[0] !== 'projects') throw new HttpError(404, 'Not found.');

  if (!parts[1]) {
    if (method === 'GET') return ok({ projects: store.listSummaries() });
    if (method === 'POST') {
      if (store.activeCount() >= limits.queued) throw new HttpError(429, `${limits.queued} captures are already queued or running. Wait for one to finish.`);
      if (!body.permission) throw new HttpError(400, 'Confirm that you own the website or have permission to copy it.');
      let url;
      try {
        url = normalize(body.url);
        await policy(url);
      } catch (e) {
        throw new HttpError(400, e.message);
      }
      if (unsafeRoute.test(new URL(url).pathname + new URL(url).search)) throw new HttpError(400, 'This address looks like a login, cart or admin route. Start from a public page instead.');
      let parent = null;
      if (body.parentProjectId != null) {
        if (!/^[a-f0-9-]{36}$/.test(String(body.parentProjectId))) throw new HttpError(400, 'Invalid parent capture.');
        parent = store.get(String(body.parentProjectId));
        if (!parent) throw new HttpError(404, 'Parent capture not found.');
        if (normalize(parent.url) !== url) throw new HttpError(400, 'Smart re-import lineage can only continue from the same capture address.');
      }
      const p = store.create({
        name: String(body.name || new URL(url).hostname.replace(/^www\./, '')).trim().slice(0, 100) || new URL(url).hostname,
        url,
        settings: settings(body.settings),
        quick: !!body.quick,
        figmaProjectId: parent?.figma?.projectId,
        captureRevision: parent ? Number(parent.figma?.captureRevision || 1) + 1 : 1,
        parentProjectId: parent?.id || null,
        figmaSettings: figmaSettings(body.figma, parent?.figma),
      });
      return ok(present(p, previewUrl), 201);
    }
    throw new HttpError(405, 'Method not allowed.');
  }

  const p = parseName(parts[1]);
  const action = parts[2];
  if (!action && method === 'GET') return ok(present(p, previewUrl));

  if (action === 'file' && method === 'GET') {
    const name = query.get('name') || 'frontend.zip';
    const isPng = SCREENSHOT.test(name);
    const isFigma = FIGMA_FILES.includes(name);
    if (!isPng && !FILES.includes(name) && !isFigma) throw new HttpError(400, 'Invalid artifact.');
    const folder = isPng ? 'screenshots' : isFigma ? 'figma' : name === 'frontend.zip' ? '' : 'export';
    const file = path.join(/*turbopackIgnore: true*/ dataDir(), p.id, folder, name);
    let stat;
    try {
      stat = await fs.stat(/*turbopackIgnore: true*/ file);
    } catch {
      throw new HttpError(404, 'This file is not ready yet.');
    }
    const slug = p.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 40) || 'capture';
    const downloadName = name === 'frontend.zip' ? `${slug}-frontend.zip`
      : name === 'figma-package.zip' ? `${slug}-figma.zip`
      : name === 'design.smfig' ? `${slug}.smfig`
      : name === 'design.smfig.json' ? `${slug}.smfig.json`
      : name === 'figma-plugin-offline.zip' ? 'sitemirror-figma-plugin-offline.zip'
      : name;
    return { status: 200, file: { path: file, size: stat.size, type: isPng ? 'image/png' : mime.lookup(name) || 'application/octet-stream', disposition: `${isPng ? 'inline' : 'attachment'}; filename="${downloadName}"` } };
  }

  if (method !== 'POST') throw new HttpError(405, 'Method not allowed.');
  switch (action) {
    case 'cancel':
      return ok(present(store.cancel(p.id), previewUrl));
    case 'capture': {
      if (p.status !== 'review') throw new HttpError(409, 'Page selection is only available after discovery.');
      const ids = new Set(Array.isArray(body.pages) ? body.pages : []);
      p.pages.forEach(page => { page.selected = ids.has(page.url) && page.status !== 'excluded'; });
      if (!p.pages.some(x => x.selected)) throw new HttpError(400, 'Select at least one page.');
      p.browserRecoveryAttempts = 0;
      store.save(p);
      return ok(present(store.requeue(p.id, 'capture'), previewUrl));
    }
    case 'retry': {
      if (!['failed', 'cancelled', 'ready_with_warnings', 'ready'].includes(p.status)) throw new HttpError(409, 'This capture cannot be retried right now.');
      p.issues = [];
      p.comparisons = [];
      p.assets = p.assets.filter(a => a.status === 'downloaded');
      p.attempt = (p.attempt || 0) + 1;
      p.browserRecoveryAttempts = 0;
      p.finishedAt = undefined;
      for (const page of p.pages) {
        if (page.status !== 'failed') continue;
        page.scanned = false;
        page.status = 'discovered';
        page.error = undefined;
        if (p.task === 'discover') page.selected = true;
      }
      store.save(p);
      return ok(present(store.requeue(p.id, p.task), previewUrl));
    }
    case 'rename': {
      const name = String(body.name || '').trim();
      if (!name) throw new HttpError(400, 'Enter a project name.');
      return ok(present(store.rename(p.id, name), previewUrl));
    }
    case 'delete': {
      if (['queued', 'running', 'review'].includes(p.status)) store.cancel(p.id);
      store.remove(p.id);
      await fs.rm(path.join(dataDir(), p.id), { recursive: true, force: true }).catch(() => {});
      return ok({ deleted: true, id: p.id });
    }
    default:
      throw new HttpError(404, 'Unknown action.');
  }
}

/** Resolve a preview request to a file under the project's export folder, or null. */
export async function previewFile(id, token, rest) {
  await store.ready();
  if (!/^[a-f0-9-]{36}$/.test(String(id))) return null;
  const p = store.get(id);
  if (!p || token !== p.previewToken || !['ready', 'ready_with_warnings'].includes(p.status)) return null;
  const root = path.join(dataDir(), p.id, 'export');
  try {
    let file = inside(root, decodeURIComponent(rest || ''));
    if ((await fs.stat(/*turbopackIgnore: true*/ file)).isDirectory()) file = path.join(/*turbopackIgnore: true*/ file, 'index.html');
    await fs.access(file);
    return { path: file, type: mime.lookup(file) || 'application/octet-stream' };
  } catch {
    return null;
  }
}

/** Security headers for captured (untrusted) HTML served by the preview. */
export const previewCsp = (frameAncestors = "'self'") => `sandbox allow-scripts; default-src 'self' data: blob:; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; media-src 'self' data: blob:; connect-src 'none'; frame-src 'none'; object-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors ${frameAncestors}`;
