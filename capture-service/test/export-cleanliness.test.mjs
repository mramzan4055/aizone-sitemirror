import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');

test('frontend package is reference-driven and excludes technical reports', () => {
  const engine = read('capture-service/src/engine.mjs');
  assert.doesNotMatch(engine, /for \(const a of \[\.\.\.assets\.map\.values\(\)\]\)[\s\S]{0,160}assets\.write\(a\)/);
  assert.match(engine, /packageOnlySiteFiles = new Set\(\['capture-report\.json', 'capture-manifest\.json', 'verification-results\.json', 'README\.md'\]\)/);
  assert.match(engine, /Assets are now written[\s\S]{0,120}only referenced files/);
});

test('adaptive mode drops hydration runtimes without downloading removed scripts', () => {
  const assets = read('capture-service/src/assets.mjs');
  assert.match(assets, /FRAMEWORK_RUNTIME/);
  assert.match(assets, /\/_nuxt/);
  assert.match(assets, /if \(keep\) \{\s*const dest = await this\.ref/);
  assert.doesNotMatch(assets, /const dest = await this\.ref\(src,[^\n]+\);\s*if \(keep\)/);
});

test('source-missing 404/410 assets are informational instead of clone-failure warnings', () => {
  const assets = read('capture-service/src/assets.mjs');
  assert.match(assets, /sourceMissing = \/HTTP \(\?:404\|410\)/);
  assert.match(assets, /tracking\.test\(url\) \|\| sourceMissing \? 'info' : 'warning'/);
});

test('unselected internal links remain live instead of creating placeholder folders', () => {
  const assets = read('capture-service/src/assets.mjs');
  const engine = read('capture-service/src/engine.mjs');
  assert.match(assets, /data-sitemirror-uncaptured/);
  assert.match(assets, /keep those links pointed at the live source/);
  assert.doesNotMatch(engine, /__sitemirror\/not-captured/);
});

test('download UI hides failed Figma artifacts and prioritises clean frontend ZIP', () => {
  const ui = read('components/app/project.tsx');
  assert.match(ui, /HTML\/CSS website ZIP/);
  assert.match(ui, /Figma import package/);
  assert.match(ui, /figmaReady/);
  assert.match(ui, /Technical files/);
  assert.match(ui, /p\.figma\.error/);
});
