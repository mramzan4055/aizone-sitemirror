// Standalone worker process (VPS / Docker). Not needed on Hostinger Web Apps,
// where the worker runs inside the Next.js process automatically.
import { startWorker, stopWorker } from './queue.mjs';

process.on('SIGTERM', stopWorker);
process.on('SIGINT', stopWorker);
await startWorker({ mode: 'standalone' });
