import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { shared } from '../src/config.mjs';
import { ensureBrowser, browserStatus, isBrowserCrashError, stopBrowserSupervisor } from '../src/browser.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');

test('ensureBrowser reuses one connected process-wide browser', async () => {
  const fake = { isConnected: () => true, close: async () => {} };
  shared.browser = {
    instance: fake,
    info: { source: 'fixture', version: '1', sandbox: false, transport: 'pipe' },
    resolved: null,
    attempts: [],
    supervisor: true,
  };
  const result = await ensureBrowser({ reason: 'unit test' });
  assert.equal(result.browser, fake);
  assert.equal(result.reused, true);
  assert.equal(browserStatus().connected, true);
  assert.equal(browserStatus().persistent, true);
  await stopBrowserSupervisor({ close: false });
  shared.browser = null;
});

test('browser crash classifier covers Playwright target-closed failures', () => {
  assert.equal(isBrowserCrashError(new Error('browserType.launch: Target page, context or browser has been closed')), true);
  assert.equal(isBrowserCrashError(new Error('TargetClosedError: Browser closed')), true);
  assert.equal(isBrowserCrashError(new Error('No usable Chromium browser could be started on this server.')), true);
  assert.equal(isBrowserCrashError(new Error('Chromium executable preflight failed: libnss3.so missing')), true);
  assert.equal(isBrowserCrashError(new Error('Chromium execution root is not executable: EACCES mounted noexec')), true);
  assert.equal(isBrowserCrashError(new Error('ordinary HTTP timeout')), false);
});

test('embedded startup prewarms Chromium and jobs no longer close it on success', () => {
  const instrumentation = read('instrumentation.ts');
  const engine = read('capture-service/src/engine.mjs');
  const queue = read('capture-service/src/queue.mjs');
  const browser = read('capture-service/src/browser.mjs');

  assert.match(instrumentation, /startBrowserSupervisor\(\{ prewarm: true \}\)/);
  assert.doesNotMatch(engine, /finally\s*\{[\s\S]{0,180}browser\.close\(/);
  assert.match(engine, /isStop\(e\) \|\| isBrowserCrashError\(e\)/);
  assert.match(queue, /Automatic recovery/);
  assert.match(queue, /restartBrowser\(`/);
  assert.match(queue, /CHROMIUM_JOB_RECOVERY_ATTEMPTS/);
  assert.match(browser, /transport: 'pipe'/);
  assert.match(browser, /Re-extracting bundled Chromium/);
  assert.match(browser, /activeHealthProbe/);
  assert.match(browser, /CHROMIUM_ACTIVE_PROBE_MS/);
  assert.match(browser, /active health probe failed/);
  // V5.5 Hostinger compatibility: keep the vendor's restricted-host process model,
  // inherit the complete server environment and rotate through executable roots/libs.
  assert.match(browser, /--single-process/);
  assert.match(browser, /--no-zygote/);
  assert.match(browser, /\.\.\.process\.env/);
  assert.match(browser, /CHROMIUM_BUNDLED_MODE/);
  assert.match(browser, /temporaryBundledTarget/);
  assert.match(browser, /persistentBundledTarget/);
  assert.match(browser, /bundled-compat-libs/);
  assert.match(browser, /Chromium executable preflight failed/);
  assert.match(browser, /Rotating Chromium candidate/);
  assert.match(browser, /executionRootProbe/);
  assert.match(browser, /CHROMIUM_RUNTIME_DIR/);
  assert.match(browser, /ensureKeeperPage/);
  assert.match(browser, /persistent-browser-ephemeral-contexts/);
  assert.doesNotMatch(browser, /!\['--single-process', '--no-zygote'/);
});
