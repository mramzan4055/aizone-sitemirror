// Durable job queue and project store on Node's built-in SQLite (Node >= 22.17).
import { randomUUID, randomBytes } from 'node:crypto';
import path from 'node:path';
import { dataDir, shared, limits } from './config.mjs';

const MIGRATIONS = [
  [1, `CREATE TABLE IF NOT EXISTS projects (
     id TEXT PRIMARY KEY, name TEXT NOT NULL, url TEXT NOT NULL,
     status TEXT NOT NULL, task TEXT NOT NULL DEFAULT 'discover',
     created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL,
     heartbeat INTEGER, lease TEXT, cancel INTEGER NOT NULL DEFAULT 0,
     payload TEXT NOT NULL
   );
   CREATE INDEX IF NOT EXISTS projects_queue ON projects(status, created_at);`],
  // Lightweight summaries so the dashboard list never parses every page/asset record.
  [2, `ALTER TABLE projects ADD COLUMN summary TEXT;`],
];

async function loadSqlite() {
  try {
    return await import('node:sqlite');
  } catch {
    throw new Error(`SiteMirror needs Node.js 22.17 or newer (built-in SQLite). This server runs ${process.version}. Select Node 22 or 24 in your hosting panel.`);
  }
}

let opening = null;
export async function ready() {
  if (shared.db) return shared.db;
  opening ??= (async () => {
    const { DatabaseSync } = await loadSqlite();
    const db = new DatabaseSync(path.join(dataDir(), 'sitemirror.sqlite'));
    db.exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000; PRAGMA synchronous=NORMAL;');
    db.exec('CREATE TABLE IF NOT EXISTS schema_migrations(version INTEGER PRIMARY KEY, applied_at INTEGER NOT NULL);');
    const applied = new Set(db.prepare('SELECT version FROM schema_migrations').all().map(r => r.version));
    for (const [version, sql] of MIGRATIONS) {
      if (applied.has(version)) continue;
      try {
        db.exec(sql);
      } catch (e) {
        if (!/duplicate column/i.test(e.message)) throw e;
      }
      db.prepare('INSERT OR IGNORE INTO schema_migrations VALUES(?, ?)').run(version, Date.now());
    }
    shared.db = db;
    return db;
  })();
  try {
    return await opening;
  } finally {
    opening = null;
  }
}

function db() {
  if (!shared.db) throw new Error('Store not initialised. Call await ready() first.');
  return shared.db;
}

export function summarize(p) {
  const pages = p.pages || [], assets = p.assets || [], issues = p.issues || [];
  const count = s => issues.filter(i => (i.severity || 'warning') === s).length;
  return {
    pagesTotal: pages.length,
    pagesSelected: pages.filter(x => x.selected && x.status !== 'excluded').length,
    pagesCaptured: pages.filter(x => x.status === 'captured').length,
    pagesFailed: pages.filter(x => x.status === 'failed').length,
    assetsSaved: assets.filter(a => a.status === 'downloaded').length,
    assetsFailed: assets.filter(a => a.status === 'failed').length,
    bytes: assets.reduce((n, a) => n + (a.size || 0), 0),
    issues: { error: count('error'), warning: count('warning'), info: count('info') },
    comparisons: (p.comparisons || []).length,
    maxDifference: (p.comparisons || []).reduce((m, c) => Math.max(m, c.difference || 0), 0),
    stage: p.stage || 'queued',
    activity: p.activity || '',
    progress: p.progress || null,
    finishedAt: p.finishedAt || null,
    root: p.root || null,
    viewports: p.settings?.viewports || [],
    figma: p.figma ? {
      status: p.figma.status || null,
      screens: p.figma.screens || 0,
      nodes: p.figma.nodes || 0,
      assets: p.figma.assets || 0,
      components: p.figma.components || 0,
      variables: p.figma.variables || 0,
      captureRevision: p.figma.captureRevision || 1,
      pluginReady: !!p.figma.pluginReady,
      pluginSetup: p.figma.pluginSetup || null,
    } : null,
  };
}

function unpack(r) {
  if (!r) return null;
  return { ...JSON.parse(r.payload), id: r.id, name: r.name, url: r.url, status: r.status, task: r.task, createdAt: r.created_at, updatedAt: r.updated_at, heartbeat: r.heartbeat, lease: r.lease, cancel: !!r.cancel };
}

export const get = id => unpack(db().prepare('SELECT * FROM projects WHERE id=?').get(String(id)));

/** Full records (used by the worker/tests). */
export const list = () => db().prepare('SELECT * FROM projects ORDER BY created_at DESC LIMIT 200').all().map(unpack);

/** Cheap list for the dashboard. */
export function listSummaries() {
  return db().prepare('SELECT id,name,url,status,task,created_at,updated_at,summary,payload FROM projects ORDER BY created_at DESC LIMIT 200').all().map(r => {
    let summary = null;
    try { summary = r.summary ? JSON.parse(r.summary) : null; } catch { summary = null; }
    if (!summary) summary = summarize(JSON.parse(r.payload)); // rows written before migration 2
    return { id: r.id, name: r.name, url: r.url, status: r.status, task: r.task, createdAt: r.created_at, updatedAt: r.updated_at, ...summary };
  });
}

export const activeCount = () => db().prepare("SELECT COUNT(*) AS n FROM projects WHERE status IN ('queued','running')").get().n;

export function create({ name, url, settings, quick, figmaProjectId, captureRevision = 1, parentProjectId = null, figmaSettings = {} }) {
  const id = randomUUID(), now = Date.now();
  const payload = {
    settings, quick, stage: 'queued', activity: 'Waiting for the capture worker', pages: [], assets: [], issues: [], comparisons: [],
    previewToken: randomBytes(24).toString('hex'), attempt: 0, browserRecoveryAttempts: 0,
    figma: {
      projectId: String(figmaProjectId || randomUUID()),
      captureRevision: Math.max(1, Number(captureRevision) || 1),
      parentProjectId: parentProjectId || null,
      fidelityProfile: figmaSettings.fidelityProfile || 'BALANCED',
      components: figmaSettings.components || 'SUGGESTED',
      tokens: figmaSettings.tokens || 'CSS_AND_INFERRED',
      interactions: figmaSettings.interactions || 'SAFE',
      motion: figmaSettings.motion || 'SAFE',
      status: 'pending',
    },
  };
  db().prepare('INSERT INTO projects(id,name,url,status,task,created_at,updated_at,payload,summary) VALUES(?,?,?,?,?,?,?,?,?)')
    .run(id, name, url, 'queued', 'discover', now, now, JSON.stringify(payload), JSON.stringify(summarize(payload)));
  return get(id);
}

export function save(p, lease) {
  const { id, name, url, status, task, createdAt, updatedAt, heartbeat, lease: _lease, cancel, ...payload } = p;
  const r = db().prepare(`UPDATE projects SET name=?,status=?,task=?,updated_at=?,payload=?,summary=? WHERE id=? ${lease ? 'AND lease=? AND cancel=0' : ''}`)
    .run(name, status, task, Date.now(), JSON.stringify(payload), JSON.stringify(summarize(payload)), id, ...(lease ? [lease] : []));
  if (lease && !r.changes) throw new Error('Job cancelled or lease expired.');
  return get(id);
}

export function claim() {
  const now = Date.now();
  db().prepare("UPDATE projects SET status=CASE WHEN cancel=1 THEN 'cancelled' ELSE 'queued' END, lease=NULL WHERE status='running' AND (heartbeat IS NULL OR heartbeat<?)").run(now - limits.staleLeaseMs);
  return unpack(db().prepare("UPDATE projects SET status='running',lease=?,heartbeat=?,updated_at=? WHERE id=(SELECT id FROM projects WHERE status='queued' ORDER BY created_at LIMIT 1) RETURNING *").get(randomUUID(), now, now));
}

export const beat = (id, lease) => !!db().prepare("UPDATE projects SET heartbeat=? WHERE id=? AND lease=? AND status='running' AND cancel=0").run(Date.now(), id, lease).changes;

export function isCancelled(id) {
  const row = db().prepare('SELECT cancel FROM projects WHERE id=?').get(id);
  return !row || !!row.cancel; // a deleted project counts as cancelled
}

export function cancel(id) {
  db().prepare(`UPDATE projects SET cancel=1,status='cancelled',updated_at=?,
      payload=json_set(payload,'$.stage','cancelled','$.activity','Capture cancelled. Retry resumes from saved checkpoints.'),
      summary=json_set(COALESCE(summary,'{}'),'$.stage','cancelled','$.activity','Capture cancelled. Retry resumes from saved checkpoints.')
    WHERE id=? AND status IN ('queued','running','review')`).run(Date.now(), id);
  return get(id);
}

export function requeue(id, task) {
  db().prepare(`UPDATE projects SET cancel=0,lease=NULL,status='queued',task=?,updated_at=?,
      payload=json_set(payload,'$.stage','queued','$.activity','Waiting for the capture worker'),
      summary=json_set(COALESCE(summary,'{}'),'$.stage','queued','$.activity','Waiting for the capture worker')
    WHERE id=?`).run(task, Date.now(), id);
  return get(id);
}

export function rename(id, name) {
  db().prepare('UPDATE projects SET name=?,updated_at=? WHERE id=?').run(String(name).slice(0, 100), Date.now(), id);
  return get(id);
}

export function remove(id) {
  return !!db().prepare("DELETE FROM projects WHERE id=? AND status NOT IN ('running')").run(id).changes;
}
