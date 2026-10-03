// Standalone worker process (VPS / Docker). Not needed on Hostinger Web Apps,
// where the worker runs inside the Next.js process automatically.
import { startWorker, stopWorker } from './queue.mjs';
import { startBrowserSupervisor, stopBrowserSupervisor } from './browser.mjs';

let shuttingDown = false;
async function shutdown() {
  if (shuttingDown) return;
  shuttingDown = true;
  stopWorker();
  await stopBrowserSupervisor({ close: true }).catch(() => {});
}
process.on('SIGTERM', shutdown);
process.on('SIGINT', shutdown);

await startWorker({ mode: 'standalone' });
startBrowserSupervisor({ prewarm: true });
