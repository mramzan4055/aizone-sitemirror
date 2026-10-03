import test from 'node:test'; import assert from 'node:assert/strict'; import fs from 'node:fs';
const read=n=>JSON.parse(fs.readFileSync(new URL(`../figma-plugin/${n}`,import.meta.url),'utf8'));
test('offline manifest permits no network',()=>assert.deepEqual(read('manifest.offline.json').networkAccess.allowedDomains,['none']));
test('live manifest only permits exact loopback endpoints',()=>{const a=read('manifest.live-link.json').networkAccess.allowedDomains;assert.deepEqual(a,['http://127.0.0.1:47653','ws://127.0.0.1:47653']);assert.ok(read('manifest.live-link.json').networkAccess.reasoning)});
