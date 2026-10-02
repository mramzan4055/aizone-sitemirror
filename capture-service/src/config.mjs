import os from 'node:os';
import path from 'node:path';
import { mkdirSync } from 'node:fs';

// One process-wide state object. Next.js may bundle this module into several server
// chunks; keeping state on globalThis guarantees a single DB handle and worker per process.
export const shared = (globalThis.__sitemirror ??= { db: null, worker: null, browser: null, dataDir: null });

export const VERSION = '3.0.0';

/**
 * Where projects, the SQLite queue and all capture artifacts live.
 * Default is OUTSIDE the app folder (~/sitemirror-data) so redeploys on
 * Hostinger (or any host that replaces the app directory) never wipe captures.
 */
export function dataDir() {
  if (shared.dataDir) return shared.dataDir;
  const dir = path.resolve(/*turbopackIgnore: true*/ process.env.DATA_DIR || path.join(os.homedir() || process.cwd(), 'sitemirror-data'));
  mkdirSync(dir, { recursive: true });
  shared.dataDir = dir;
  return dir;
}

export const limits = {
  queued: Number(process.env.MAX_QUEUED_JOBS || 5),
  staleLeaseMs: 45000,
  workerOfflineMs: 30000,
};
