import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');

test('V5.5 uses native ESM Next config and webpack production build on Hostinger', () => {
  const pkg = JSON.parse(read('package.json'));
  assert.equal(pkg.version, '5.5.0');
  assert.equal(pkg.scripts.build, 'next build --webpack');
  assert.equal(fs.existsSync(path.join(root, 'next.config.ts')), false);
  assert.equal(fs.existsSync(path.join(root, 'next.config.mjs')), true);
  const next = read('next.config.mjs');
  assert.match(next, /serverExternalPackages/);
  assert.match(next, /@sparticuz\/chromium/);
  assert.match(next, /outputFileTracingIncludes/);
});

test('V5.5 Chromium launcher detects noexec roots and prefers persistent executable storage', () => {
  const browser = read('capture-service/src/browser.mjs');
  assert.match(browser, /executionRootProbe/);
  assert.match(browser, /mounted noexec/);
  assert.match(browser, /CHROMIUM_RUNTIME_DIR/);
  assert.match(browser, /BUNDLED_CHROMIUM_CACHE_KEY/);
  assert.match(browser, /chmodSync\(executablePath, 0o755\)/);
  assert.match(browser, /persistentBundledTarget/);
  assert.match(browser, /homeBundledTarget/);
  assert.match(browser, /projectBundledTarget/);
  assert.match(browser, /temporaryBundledTarget/);
  const autoStart = browser.indexOf('// V5.5 deliberately prefers');
  const autoReturn = browser.indexOf('return uniqueTargets([', autoStart);
  const autoBlock = browser.slice(autoReturn, browser.indexOf(']);', autoReturn) + 3);
  assert.ok(autoBlock.indexOf('persistent') < autoBlock.indexOf('temporary'), autoBlock);
});

test('V5.5 keeps one warm browser and closes capture contexts instead of the browser', () => {
  const browser = read('capture-service/src/browser.mjs');
  const engine = read('capture-service/src/engine.mjs');
  assert.match(browser, /ensureKeeperPage/);
  assert.match(browser, /persistent-browser-ephemeral-contexts/);
  assert.doesNotMatch(engine, /finally\s*\{[\s\S]{0,180}browser\.close\(/);
  assert.match(engine, /await ctx\.close\(\)\.catch/);
});

test('V5.5 Figma package is explicit about SMFIG vs native .fig and avoids invalid manifest delivery', () => {
  const compiler = read('capture-service/src/figma/compiler.mjs');
  const project = read('components/app/project.tsx');
  assert.match(compiler, /buildFigmaImportGuide/);
  assert.match(compiler, /manifest\.template\.json/);
  assert.equal(fs.existsSync(path.join(root,'figma-plugin/manifest.json')), false);
  assert.equal(fs.existsSync(path.join(root,'figma-plugin/manifest.template.json')), true);
  assert.equal(fs.existsSync(path.join(root,'figma-plugin/prepare-manifest.mjs')), true);
  assert.equal(fs.existsSync(path.join(root,'figma-plugin/SETUP_PLUGIN_ID.cmd')), true);
  assert.match(compiler, /SETUP_REQUIRED\.txt/);
  assert.match(compiler, /pluginReady/);
  assert.match(compiler, /not Figma's proprietary/);
  assert.match(project, /SiteMirror design bundle \(\.smfig\)/);
  assert.match(project, /not a native \.fig upload/);
});
