import test from 'node:test'; import assert from 'node:assert/strict'; import fs from 'node:fs';
import { packSmfigBundle, unpackSmfigBundle } from '../src/shared/bundle.mjs';
const doc=JSON.parse(fs.readFileSync(new URL('../examples/minimal.smfig.json',import.meta.url),'utf8'));

test('bundle roundtrip preserves document/assets and is deterministic',()=>{
  const assets={b:{mime:'image/png',bytes:Buffer.from([4,5])},a:{mime:'image/svg+xml',bytes:Buffer.from('<svg/>')}};
  const one=packSmfigBundle(doc,assets), two=packSmfigBundle(doc,{a:assets.a,b:assets.b});
  assert.deepEqual(one,two);
  const out=unpackSmfigBundle(one);assert.deepEqual(out.document,doc);assert.equal(out.assets.a.bytes.toString(),'<svg/>');assert.deepEqual([...out.assets.b.bytes],[4,5]);
});

test('bundle detects corrupt asset',()=>{
  const b=packSmfigBundle(doc,{a:{bytes:Buffer.from('hello')}}); const corrupt=Buffer.from(b); corrupt[corrupt.length-1]^=1;
  assert.throws(()=>unpackSmfigBundle(corrupt),/hash mismatch/);
});
