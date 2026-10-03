import { handle } from './service.mjs';
import { startBrowserSupervisor, stopBrowserSupervisor } from './browser.mjs';
const mark = { ok: '\x1b[32mOK\x1b[0m', warn: '\x1b[33mWARN\x1b[0m', error: '\x1b[31mFAIL\x1b[0m' };

startBrowserSupervisor({ prewarm: false });
const { json: d } = await handle({ method: 'GET', route: 'diagnostics', mode: process.env.CAPTURE_API_URL ? 'remote' : 'embedded', previewUrl: () => '' });
console.log(`SiteMirror ${d.version} · ${d.node} · ${d.platform}`);
console.log('Testing persistent Chromium (first run may extract the bundled browser)...');
const { json: b } = await handle({ method: 'POST', route: 'diagnostics/browser', mode: 'embedded', previewUrl: () => '' });
for (const c of d.checks.filter(c => !['browser', 'worker'].includes(c.id))) console.log(` ${mark[c.level]} ${c.label.padEnd(28)} ${c.detail}`);
if (b.ok) console.log(` ${mark[b.sandbox ? 'ok' : 'warn']} ${'Chromium browser'.padEnd(28)} ${b.source} · v${b.version} · ${b.launchProfile || 'default'}${b.extractionRoot ? ` · ${b.extractionRoot}` : ''} · ${b.reused ? 'already warm' : `started in ${b.launchMs || b.totalMs} ms`}${b.sandbox ? '' : ' · no OS sandbox'} · supervisor active`);
else {
  console.log(` ${mark.error} ${'Chromium browser'.padEnd(28)} ${b.error}`);
  for (const a of b.attempts || []) console.log(`      ${a.source}: ${a.error}`);
}
await stopBrowserSupervisor({ close: true }).catch(() => {});
process.exitCode = b.ok && !d.checks.some(c => c.level === 'error' && c.id !== 'worker') ? 0 : 1;
