import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import http from 'node:http';

const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'sitemirror-api-'));
process.env.DATA_DIR = dir;
const { ready, create, get, save } = await import('../src/store.mjs');
await ready();

async function freePort() {
  const s = http.createServer();
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  const p = s.address().port;
  await new Promise(r => s.close(r));
  return p;
}

test('API auth, target protection, selection, cancellation, deletion, downloads and isolated preview', async () => {
  const port = await freePort(), previewPort = await freePort(), key = randomBytes(32).toString('hex');
  const child = spawn(process.execPath, ['src/server.mjs'], { cwd: new URL('..', import.meta.url), env: { ...process.env, DATA_DIR: dir, PORT: String(port), PREVIEW_PORT: String(previewPort), CAPTURE_API_KEY: key, PREVIEW_ORIGIN: `http://127.0.0.1:${previewPort}`, EMBED_WORKER: 'false' }, stdio: ['ignore', 'pipe', 'pipe'] });
  await new Promise((resolve, reject) => {
    const t = setTimeout(() => reject(new Error('API startup timeout')), 10000);
    child.stdout.on('data', d => { if (d.toString().includes('SiteMirror API ready')) { clearTimeout(t); resolve(); } });
    child.on('exit', c => reject(new Error('API exited ' + c)));
  });
  const request = (route, body) => fetch(`http://127.0.0.1:${port}/api/${route}`, { method: body ? 'POST' : 'GET', headers: { Authorization: 'Bearer ' + key, 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
  try {
    assert.equal((await fetch(`http://127.0.0.1:${port}/api/health`)).status, 401);
    assert.equal((await (await request('health')).json()).connected, true);
    assert.equal((await request('projects', { url: 'http://127.0.0.1', permission: true })).status, 400);
    assert.equal((await request('projects', { url: 'https://example.com', permission: false })).status, 400);
    const bad = await (await request('projects', { url: 'not a url at all', permission: true })).json();
    assert.match(bad.error, /valid website URL|Domain not found|DNS/);

    let p = create({ name: 'API fixture', url: 'https://example.com/', settings: {}, quick: false });
    p.status = 'review';
    p.pages = [{ url: p.url, status: 'discovered', selected: true }];
    save(p);
    let response = await request('projects/' + p.id + '/capture', { pages: [p.url] });
    assert.equal(response.status, 200);
    assert.equal((await response.json()).status, 'queued');
    assert.equal((await (await request('projects/' + p.id + '/cancel', {})).json()).status, 'cancelled');
    assert.equal((await (await request('projects/' + p.id + '/retry', {})).json()).status, 'queued');

    const list = await (await request('projects')).json();
    assert.equal(list.projects[0].pages, undefined, 'list returns summaries only');
    assert.equal(typeof list.projects[0].pagesTotal, 'number');

    p = get(p.id);
    p.status = 'ready';
    p.pages[0].status = 'captured';
    save(p);
    await fs.mkdir(path.join(dir, p.id, 'export'), { recursive: true });
    await fs.writeFile(path.join(dir, p.id, 'export/index.html'), '<h1>Untrusted fixture</h1>');
    await fs.writeFile(path.join(dir, p.id, 'frontend.zip'), 'zip fixture');
    const data = await (await request('projects/' + p.id)).json();
    assert(data.previewUrl.includes(String(previewPort)));
    assert.equal(data.previewToken, undefined);
    assert.equal(data.lease, undefined);
    const preview = await fetch(data.previewUrl);
    assert.equal(preview.status, 200);
    assert.match(preview.headers.get('content-security-policy'), /sandbox allow-scripts/);
    assert.match(preview.headers.get('content-security-policy'), /form-action 'none'/);
    assert.equal((await fetch(data.previewUrl, { method: 'POST' })).status, 405);
    assert.equal((await fetch(data.previewUrl.replace(/[a-f0-9]{48}/, 'f'.repeat(48)))).status, 404, 'wrong capability token');
    assert.equal((await request('projects/' + p.id + '/file?name=../../sitemirror.sqlite')).status, 400);
    const zip = await request('projects/' + p.id + '/file?name=frontend.zip');
    assert.equal(zip.status, 200);
    assert.match(zip.headers.get('content-disposition'), /api-fixture-frontend\.zip/);

    assert.equal((await (await request('projects/' + p.id + '/delete', {})).json()).deleted, true);
    assert.equal((await request('projects/' + p.id)).status, 404);
    await assert.rejects(fs.access(path.join(dir, p.id)), 'project files removed');
  } finally {
    child.kill('SIGTERM');
    await new Promise(r => child.on('exit', r));
  }
});
