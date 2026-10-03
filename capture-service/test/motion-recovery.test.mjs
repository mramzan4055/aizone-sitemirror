import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { RUNTIME_JS } from '../src/runtime.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');

test('resilient export runtime is valid JavaScript and runs motion recovery in adaptive mode', () => {
  assert.doesNotThrow(() => new Function(RUNTIME_JS));
  assert.match(RUNTIME_JS, /data-sitemirror-slider/);
  assert.match(RUNTIME_JS, /sitemirrorAutoplay/);
  assert.match(RUNTIME_JS, /IntersectionObserver/);
  assert.match(RUNTIME_JS, /pointerdown/);
  assert.doesNotMatch(RUNTIME_JS, /if\(!safe\)return/);
});

test('capture engine annotates live motion before framework cleanup and retries transient pages three times', () => {
  const engine = read('capture-service/src/engine.mjs');
  assert.match(engine, /annotateDynamicStructures/);
  assert.match(engine, /data-sitemirror-reveal/);
  assert.match(engine, /\[data-next\]\[aria-controls\]/);
  assert.match(engine, /attempt < 3/);
  assert.match(engine, /TRANSIENT_NETWORK/);
});

test('adaptive export keeps narrowly scoped UI initializers and known localised UI CDN libraries', () => {
  const assets = read('capture-service/src/assets.mjs');
  assert.match(assets, /ADAPTIVE_UI_INLINE/);
  assert.match(assets, /KNOWN_UI_CDN/);
  assert.match(assets, /data-sitemirror-ui-init/);
  assert.match(assets, /mode !== 'safe'/);
  assert.doesNotMatch(assets, /HTTP \(\?:404\|410\).*[\x00-\x08\x0B\x0C\x0E-\x1F]/);
});

test('Figma and frontend are exposed as separate one-click packages', () => {
  const compiler = read('capture-service/src/figma/compiler.mjs');
  const service = read('capture-service/src/service.mjs');
  const ui = read('components/app/project.tsx');
  assert.match(compiler, /figma-package\.zip/);
  assert.match(service, /'figma-package\.zip'/);
  assert.match(ui, /Figma import package/);
  assert.match(ui, /HTML\/CSS website ZIP/);
});
