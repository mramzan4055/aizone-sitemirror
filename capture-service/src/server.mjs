// Standalone capture API + isolated preview, for running captures on a separate
// server (VPS/Docker) while the dashboard runs elsewhere with CAPTURE_API_URL set.
// On Hostinger Web Apps you do NOT need this file: the dashboard embeds everything.
import http from 'node:http';
import { createReadStream } from 'node:fs';
import { timingSafeEqual } from 'node:crypto';
import { handle, previewFile, previewCsp, HttpError } from './service.mjs';
import { ready } from './store.mjs';
import { startBrowserSupervisor, stopBrowserSupervisor } from './browser.mjs';

const key = process.env.CAPTURE_API_KEY;
if (!key || key.length < 32 || key.startsWith('replace-')) throw new Error('Set CAPTURE_API_KEY to a random secret of at least 32 characters.');
const previewOrigin = (process.env.PREVIEW_ORIGIN || `http://localhost:${process.env.PREVIEW_PORT || 4011}`).replace(/\/$/, '');
const bind = process.env.API_BIND || '127.0.0.1';
await ready();

function auth(req) {
  const a = Buffer.from(req.headers.authorization || ''), b = Buffer.from('Bearer ' + key);
  return a.length === b.length && timingSafeEqual(a, b);
}
function json(res, status, data) {
  res.writeHead(status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store', 'X-Content-Type-Options': 'nosniff' });
  res.end(JSON.stringify(data));
}
async function readBody(req) {
  let s = '';
  for await (const chunk of req) {
    s += chunk;
    if (s.length > 65536) throw new HttpError(413, 'Request too large.');
  }
  try {
    return JSON.parse(s || '{}');
  } catch {
    throw new HttpError(400, 'Invalid JSON body.');
  }
}

const api = http.createServer(async (req, res) => {
  try {
    if (!auth(req)) return json(res, 401, { error: 'Invalid capture service credentials.' });
    const u = new URL(req.url, 'http://api');
    if (!u.pathname.startsWith('/api/')) return json(res, 404, { error: 'Not found' });
    const result = await handle({
      method: req.method,
      route: u.pathname.slice(5),
      query: u.searchParams,
      body: req.method === 'POST' ? await readBody(req) : {},
      mode: 'remote',
      previewUrl: (id, token) => `${previewOrigin}/p/${id}/${token}/index.html`,
    });
    if (result.file) {
      res.writeHead(200, { 'Content-Type': result.file.type, 'Content-Length': result.file.size, 'Content-Disposition': result.file.disposition, 'X-Content-Type-Options': 'nosniff', 'Cache-Control': 'private, no-store' });
      return void createReadStream(result.file.path).pipe(res);
    }
    json(res, result.status, result.json);
  } catch (e) {
    json(res, e.status || 400, { error: e.message });
  }
});
api.listen(Number(process.env.PORT || 4010), bind, () => console.log(`SiteMirror API ready on ${bind}:${process.env.PORT || 4010}`));

const preview = http.createServer(async (req, res) => {
  try {
    if (req.method !== 'GET' && req.method !== 'HEAD') {
      res.writeHead(405);
      return void res.end();
    }
    const parts = new URL(req.url, 'http://preview').pathname.split('/');
    if (parts[1] !== 'p') throw new Error();
    const file = await previewFile(parts[2], parts[3], parts.slice(4).join('/'));
    if (!file) throw new Error();
    res.writeHead(200, {
      'Content-Type': file.type, 'X-Content-Type-Options': 'nosniff', 'Referrer-Policy': 'no-referrer', 'Cache-Control': 'no-store', 'Access-Control-Allow-Origin': '*',
      'Content-Security-Policy': previewCsp(process.env.DASHBOARD_ORIGIN || '*'),
    });
    if (req.method === 'HEAD') return void res.end();
    createReadStream(file.path).pipe(res);
  } catch {
    res.writeHead(404, { 'Content-Type': 'text/plain' });
    res.end('Preview not available.');
  }
});
preview.listen(Number(process.env.PREVIEW_PORT || 4011), bind, () => console.log('Isolated preview ready'));

// Optional: run the worker in this same process (simplest VPS setup: one PM2 app).
// Import lazily so the API and preview can still start for diagnostics before heavy
// capture dependencies/Chromium are installed. Production capture still requires them.
let stopWorker = () => {};
if (process.env.EMBED_WORKER === 'true') {
  const queue = await import('./queue.mjs');
  stopWorker = queue.stopWorker;
  await queue.startWorker({ mode: 'embedded-api' });
  startBrowserSupervisor({ prewarm: true });
}
const shutdown = async () => {
  stopWorker();
  await stopBrowserSupervisor({ close: true }).catch(() => {});
  api.close();
  preview.close();
  setTimeout(() => process.exit(0), 2000).unref();
};
process.on('SIGTERM', shutdown);
process.on('SIGINT', shutdown);
