// End-to-end capture of the controlled fixture with a real Chromium.
// The start URL (fixture.test) 301-redirects to www.fixture.test — the exact situation
// that made every real-world capture fail in v1.
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import path from 'node:path';
import http from 'node:http';
import mime from '../src/mime.mjs';
import JSZip from 'jszip';
import { load } from 'cheerio';
import { runJob } from '../src/engine.mjs';
import { launchBrowser } from '../src/browser.mjs';
import { createPolicy } from '../src/security.mjs';
import { fixtureServer } from './fixture-server.mjs';

const fixture = await fixtureServer({ canonicalHost: 'www.fixture.test' });
const out = path.resolve('test-output');
await fs.rm(out, { recursive: true, force: true });
const start = `http://fixture.test:${fixture.port}/`;
const validate = createPolicy([`http://fixture.test:${fixture.port}`, `http://www.fixture.test:${fixture.port}`]);
const job = {
  id: 'fixture-test', name: 'Evergreen Studio', url: start, status: 'running', task: 'discover', quick: true, createdAt: Date.now(), updatedAt: Date.now(),
  settings: { mode: 'multi', maxPages: 20, depth: 2, include: [], exclude: [], subdomains: false, viewports: ['desktop', 'tablet', 'mobile'], delayMs: 200, maxMinutes: 10, maxBytes: 100 * 1024 * 1024, scripts: 'safe', seoMode: 'neutralize', settleMs: 900 },
  pages: [], assets: [], issues: [], comparisons: [],
};
let checkpoints = 0;
const started = Date.now();
try {
  await runJob(job, { dir: out, validate, checkpoint: async p => { checkpoints++; p.updatedAt = Date.now(); await fs.writeFile(path.join(out, 'checkpoint.json'), JSON.stringify(p)); } });
  assert.equal(job.root, `http://www.fixture.test:${fixture.port}/`, 'redirected start URL becomes the capture root');
  assert.equal(job.pages.filter(p => p.status === 'captured').length, 3, 'three pages captured');
  assert.ok(job.status.startsWith('ready'), 'job finished');
  assert(job.assets.some(a => a.status === 'failed' && a.url.includes('intentional-missing')), 'missing asset reported');
  assert(job.issues.some(i => i.type === 'form' && i.severity === 'info'), 'forms reported as info');
  assert(job.issues.every(i => ['error', 'warning', 'info'].includes(i.severity)), 'every issue has a severity');
  assert(job.comparisons.length >= 9, 'comparisons recorded');
  assert(job.assets.some(a => a.type.includes('font') || a.path?.endsWith('.ttf')), 'font localised');
  assert(checkpoints > 6);
  assert(job.pages.some(p => p.url.endsWith('/old-about') && p.status === 'excluded'), 'redirecting duplicate page is excluded');
  assert(job.pages.some(p => p.url.endsWith('/private/') && p.status === 'excluded'), 'robots-excluded internal page is discovered but not captured');
  assert.equal(job.pages.find(p => p.url.endsWith('/about/'))?.path, 'about/index.html', 'clean route generated for about page');
  assert.equal(job.pages.find(p => p.url.endsWith('/contact/'))?.path, 'contact/index.html', 'clean route generated for contact page');
  assert(job.issues.some(i => i.url?.endsWith('/redirect-image.png') && /blocked/i.test(i.message)), 'redirect to a private address is blocked');
  const zip = await JSZip.loadAsync(await fs.readFile(path.join(out, 'frontend.zip')));
  for (const f of ['index.html', 'capture-report.json', 'capture-manifest.json', 'README.md', 'assets/js/sitemirror-runtime.js']) assert(zip.file(f), f);
  for (const a of job.assets.filter(a => a.status === 'downloaded')) assert(zip.file(a.path), a.path);
  const zipped = await zip.file('index.html').async('string');
  assert.equal(zipped, await fs.readFile(path.join(out, 'export/index.html'), 'utf8'), 'zip content matches export');

  const server = http.createServer(async (req, res) => {
    try {
      let f = path.join(out, 'export', new URL(req.url, 'http://local').pathname);
      if ((await fs.stat(f)).isDirectory()) f = path.join(f, 'index.html');
      res.setHeader('Content-Type', mime.lookup(f) || 'application/octet-stream');
      res.end(await fs.readFile(f));
    } catch {
      res.writeHead(404);
      res.end();
    }
  });
  await new Promise(r => server.listen(0, '127.0.0.1', r));
  const base = `http://127.0.0.1:${server.address().port}`;
  const { browser } = await launchBrowser();
  try {
    const p = await browser.newPage({ viewport: { width: 390, height: 844 } });
    await p.goto(base);
    const privateHref = await p.locator('#private-link').getAttribute('href');
    assert.match(privateHref || '', /__sitemirror\/not-captured\/index\.html$/);
    assert.equal((privateHref || '').includes('fixture.test'), false, 'uncaptured same-site link never points back to live source');
    const exportedHome = await fs.readFile(path.join(out, 'export/index.html'), 'utf8');
    assert.equal(exportedHome.includes('animation-duration:0s!important'), false, 'capture does not poison exported animation CSS');
    assert.equal(/rel=["']canonical["']/i.test(exportedHome), false, 'source canonical is neutralised by default');
    assert.equal(/application\/ld\+json/i.test(exportedHome), false, 'source-domain JSON-LD is neutralised by default');
    assert.equal(/id=["']delayed-hero["'][^>]*opacity\s*:\s*0/i.test(exportedHome), false, 'delayed hero is serialised after it settles');
    const mobileHome = job.comparisons.find(c => new URL(c.page).pathname === '/' && c.viewport === 'mobile' && c.state === 'default');
    assert.equal(mobileHome?.missingText.includes('Desktop-only footer text must not be compared against mobile.'), false, 'mobile verification uses mobile source text');
    await p.locator('#menu-toggle').click();
    assert.equal(await p.locator('#mobile-menu').isVisible(), true);
    await p.locator('#menu-toggle').click();
    assert.equal(await p.locator('#mobile-menu').isVisible(), false);
    await p.locator('summary').click();
    assert.equal(await p.locator('details').getAttribute('open'), '');
    await p.getByRole('tab', { name: 'Specifications' }).click();
    assert.equal(await p.locator('#panel-two').isVisible(), true);
    await p.locator('[data-next]').click();
    assert.match(await p.locator('[data-slide]:visible').innerText(), /Second slide/);
    const contact = job.pages.find(p => p.url.endsWith('/contact/'));
    await p.goto(base + '/' + contact.path);
    assert.equal(await p.locator('form').getAttribute('action'), null);
    assert.equal(await p.locator('button[data-sitemirror-blocked]').getAttribute('type'), 'button');
    await p.locator('button[data-sitemirror-blocked]').click();
    assert.equal(fixture.submits(), 0);
    for (const page of job.pages.filter(p => p.status === 'captured')) {
      const $ = load(await fs.readFile(path.join(out, 'export', page.path), 'utf8'));
      for (const el of $('a[href]').toArray()) {
        const href = $(el).attr('href');
        if (href.startsWith('./') || href.startsWith('../')) await fs.access(new URL(href, 'file://' + path.join(out, 'export', page.path)));
      }
    }
  } finally {
    await browser.close();
    await new Promise(r => server.close(r));
  }
  const bySeverity = s => job.issues.filter(i => i.severity === s).length;
  const summary = {
    passed: true, seconds: Math.round((Date.now() - started) / 1000), status: job.status, startUrl: start, capturedFrom: job.root, browser: job.browser?.source,
    pages: job.pages.length, downloadedAssets: job.assets.filter(a => a.status === 'downloaded').length, missingAssets: job.assets.filter(a => a.status === 'failed').length,
    comparisons: job.comparisons.length, checkpoints, formsSubmitted: fixture.submits(), issues: { error: bySeverity('error'), warning: bySeverity('warning'), info: bySeverity('info') },
    tested: ['www redirect of the start URL', 'mid-crawl redirect de-duplicated', 'redirect to a private address blocked', 'real browser capture', 'multi-page discovery', 'streamed ZIP contents', 'internal links', 'CSS imports and backgrounds', 'local font', 'srcset and lazy images', 'mobile menu open/close', 'native accordion', 'ARIA tabs', 'local slider', 'form disabled', 'intentional missing resource reported', 'same-viewport text comparison', 'SEO neutralisation', 'delayed hero settling', 'desktop/tablet/mobile comparisons'],
    visualDifferences: job.comparisons.map(c => ({ viewport: c.viewport, page: new URL(c.page).pathname, state: c.state, difference: c.difference })),
  };
  await fs.writeFile(path.join(out, 'acceptance-results.json'), JSON.stringify(summary, null, 2));
  console.log(JSON.stringify({ ...summary, visualDifferences: `${summary.visualDifferences.length} comparisons, max ${Math.max(...summary.visualDifferences.map(v => v.difference))}%` }, null, 2));
} finally {
  await new Promise(r => fixture.server.close(r));
}
