// The background worker loop. Runs either inside the Next.js process (embedded mode,
// started from instrumentation.ts) or as its own process (`npm run worker`).
import fs from 'node:fs/promises';
import path from 'node:path';
import { ready, claim, save, beat, get, isCancelled } from './store.mjs';
import { runJob, StopError } from './engine.mjs';
import { ensureWarmBrowser } from './browser.mjs';
import { dataDir, shared, limits } from './config.mjs';

const sleep = ms => new Promise(r => setTimeout(r, ms));

export function workerInfo() {
  const w = shared.worker;
  if (!w) return null;
  return { running: w.running, mode: w.mode, startedAt: w.startedAt, lastBeat: w.lastBeat, processed: w.processed, current: w.current, lastError: w.lastError, online: w.running && Date.now() - w.lastBeat < limits.workerOfflineMs };
}

/** Heartbeat written by any worker process sharing this DATA_DIR. */
export async function heartbeatAge() {
  try {
    const stamp = Number(await fs.readFile(path.join(dataDir(), 'worker-heartbeat'), 'utf8'));
    return Date.now() - stamp;
  } catch {
    return Infinity;
  }
}

export async function startWorker({ mode = 'standalone' } = {}) {
  if (shared.worker?.running) return shared.worker;
  const state = (shared.worker = { running: true, mode, startedAt: Date.now(), lastBeat: Date.now(), processed: 0, current: null, lastError: null, stopping: false });
  await ready();

  // Background pre-warm Chromium so it is already extracted, linked, and ready 24/7
  ensureWarmBrowser().catch(() => {});

  const beatFile = path.join(dataDir(), 'worker-heartbeat');
  const writeBeat = () => {
    state.lastBeat = Date.now();
    return fs.writeFile(beatFile, String(state.lastBeat)).catch(() => {});
  };
  await writeBeat();
  state.timer = setInterval(writeBeat, 5000);
  state.timer.unref?.();

  // Periodic supervisor check: ensures Chromium readiness and stale lock cleanup
  state.supervisorTimer = setInterval(() => {
    ensureWarmBrowser().catch(() => {});
  }, 10 * 60 * 1000);
  state.supervisorTimer.unref?.();

  (async () => {
    while (!state.stopping) {
      let job;
      try {
        job = claim();
      } catch (e) {
        state.lastError = e.message;
        await sleep(3000);
        continue;
      }
      if (!job) {
        await sleep(1500);
        continue;
      }
      const lease = job.lease;
      state.current = { id: job.id, name: job.name, since: Date.now() };
      let lost = false, checkedAt = 0, cancelled = false;
      const heartbeat = setInterval(() => {
        try { if (!beat(job.id, lease)) lost = true; } catch { /* db busy; retry next tick */ }
      }, 5000);
      heartbeat.unref?.();
      const isStopped = () => {
        if (lost || state.stopping) return true;
        if (Date.now() - checkedAt > 1000) {
          checkedAt = Date.now();
          try { cancelled = isCancelled(job.id); } catch { /* keep last value */ }
        }
        return cancelled;
      };
      try {
        await runJob(job, { dir: path.join(dataDir(), job.id), isCancelled: isStopped, checkpoint: p => save(p, lease) });
        state.processed++;
        state.lastError = null;
      } catch (e) {
        let latest = null;
        try { latest = get(job.id); } catch { /* ignore */ }
        if (latest?.lease === lease && !latest.cancel && !state.stopping) {
          Object.assign(job, { status: 'failed', stage: 'failed', activity: e.message.split('\n')[0].slice(0, 300), progress: null });
          job.issues.push({ type: 'job', severity: 'error', message: e.message.slice(0, 500), url: job.url });
          try { save(job, lease); } catch { /* lease lost */ }
        }
        if (!(e instanceof StopError)) {
          state.lastError = e.message.split('\n')[0];
          console.error('[SiteMirror] Capture ended:', state.lastError);
        }
      } finally {
        clearInterval(heartbeat);
        state.current = null;
      }
    }
    clearInterval(state.timer);
    state.running = false;
  })();
  console.log(`[SiteMirror] Capture worker ready (${mode}, one job at a time). Data: ${dataDir()}`);
  return state;
}

export function stopWorker() {
  if (shared.worker) shared.worker.stopping = true;
}
