import fs from 'node:fs/promises';
import path from 'node:path';
import { dataDir, shared } from './config.mjs';

// Lightweight worker observability deliberately kept separate from queue.mjs so
// health/API routes do not import the Chromium/capture dependency graph.
export function workerInfo() {
  const w = shared.worker;
  if (!w) return null;
  return {
    running: w.running,
    mode: w.mode,
    startedAt: w.startedAt,
    lastBeat: w.lastBeat,
    processed: w.processed,
    current: w.current,
    lastError: w.lastError,
    online: w.running && Date.now() - w.lastBeat < 20000,
  };
}

export async function heartbeatAge() {
  try {
    const stamp = Number(await fs.readFile(path.join(dataDir(), 'worker-heartbeat'), 'utf8'));
    return Number.isFinite(stamp) ? Date.now() - stamp : Infinity;
  } catch {
    return Infinity;
  }
}
