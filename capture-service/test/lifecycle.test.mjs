import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { DatabaseSync } from 'node:sqlite';

const root = await fs.mkdtemp(path.join(os.tmpdir(), 'sitemirror-lifecycle-'));
process.env.DATA_DIR = root;
const store = await import('../src/store.mjs');
await store.ready();

test('durable checkpoints survive process reload; cancellation and retry preserve completed pages', () => {
  const p = store.create({ name: 'fixture', url: 'https://example.com', settings: {}, quick: false });
  let claimed = store.claim();
  assert.equal(claimed.id, p.id);
  claimed.pages = [{ url: p.url, status: 'captured', path: 'index.html', selected: true }];
  store.save(claimed, claimed.lease);
  const read = spawnSync(process.execPath, ['--input-type=module', '-e', `import {ready,get} from ${JSON.stringify(new URL('../src/store.mjs', import.meta.url).href)}; await ready(); console.log(JSON.stringify(get(${JSON.stringify(p.id)})));`], { env: { ...process.env, DATA_DIR: root }, encoding: 'utf8' });
  assert.equal(read.status, 0, read.stderr);
  assert.equal(JSON.parse(read.stdout).pages[0].status, 'captured');
  store.cancel(p.id);
  assert.equal(store.get(p.id).activity.startsWith('Capture cancelled'), true, 'cancel updates the visible activity');
  assert.equal(store.beat(p.id, claimed.lease), false);
  assert.throws(() => store.save(claimed, claimed.lease));
  store.requeue(p.id, 'capture');
  claimed = store.claim();
  assert.equal(claimed.pages[0].status, 'captured');
  assert.equal(claimed.cancel, false);
});

test('stale jobs are reclaimed with new leases and old workers cannot overwrite them', () => {
  const stale = store.list()[0];
  const db = new DatabaseSync(path.join(root, 'sitemirror.sqlite'));
  db.prepare('UPDATE projects SET heartbeat=? WHERE id=?').run(Date.now() - 60000, stale.id);
  db.close();
  const reclaimed = store.claim();
  assert.equal(reclaimed.id, stale.id);
  assert.notEqual(reclaimed.lease, stale.lease);
  assert.throws(() => store.save(stale, stale.lease));
  assert.equal(store.beat(reclaimed.id, reclaimed.lease), true);
  store.cancel(reclaimed.id);
});

test('summaries are stored for the dashboard list and deleted projects count as cancelled', () => {
  const p = store.create({ name: 'summary', url: 'https://example.org/', settings: { viewports: ['desktop'] }, quick: true });
  p.pages = [{ url: p.url, status: 'captured', selected: true }, { url: p.url + 'x', status: 'failed', selected: true }];
  p.issues = [{ type: 'asset', severity: 'warning', message: 'x', url: p.url }, { type: 'seo', severity: 'info', message: 'y', url: p.url }];
  store.save(p);
  const s = store.listSummaries().find(x => x.id === p.id);
  assert.equal(s.pagesCaptured, 1);
  assert.equal(s.pagesFailed, 1);
  assert.deepEqual(s.issues, { error: 0, warning: 1, info: 1 });
  assert.equal(s.pages, undefined, 'summaries never include page records');
  store.cancel(p.id);
  assert.equal(store.remove(p.id), true);
  assert.equal(store.isCancelled(p.id), true);
});
