// `npm run doctor` — checks this server can run captures and prints what to fix.
import { handle } from './service.mjs';

const mark = { ok: '✔', warn: '!', error: '✘' };
const { json: d } = await handle({ method: 'GET', route: 'diagnostics', mode: process.env.CAPTURE_API_URL ? 'remote' : 'embedded', previewUrl: () => '' });
console.log(`\nSiteMirror ${d.version} · ${d.node} · ${d.platform}\nData folder: ${d.dataDir}\n`);
console.log('Testing Chromium (first run extracts the bundled browser, ~5-20 s)...');
const { json: b } = await handle({ method: 'POST', route: 'diagnostics/browser', mode: 'embedded', previewUrl: () => '' });
for (const c of d.checks.filter(c => !['browser', 'worker'].includes(c.id))) console.log(` ${mark[c.level]} ${c.label.padEnd(28)} ${c.detail}`);
if (b.ok) console.log(` ${mark[b.sandbox ? 'ok' : 'warn']} ${'Chromium browser'.padEnd(28)} ${b.source} · v${b.version} · started in ${b.launchMs} ms${b.sandbox ? '' : ' · no OS sandbox'}`);
else {
  console.log(` ${mark.error} ${'Chromium browser'.padEnd(28)} ${b.error}`);
  for (const a of b.attempts || []) console.log(`     - ${a.source}: ${a.error}`);
}
console.log('');
process.exit(b.ok ? 0 : 1);
