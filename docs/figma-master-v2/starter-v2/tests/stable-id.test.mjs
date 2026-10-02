import test from 'node:test'; import assert from 'node:assert/strict';
import { stableId, screenCaptureId, sanitizeIdentity, canonicalRoute } from '../src/shared/stable-id.mjs';

test('stable IDs are deterministic and input-sensitive', () => {
  const a=stableId('node',{x:1,y:'a'}), b=stableId('node',{y:'a',x:1}), c=stableId('node',{x:2,y:'a'});
  assert.equal(a,b); assert.notEqual(a,c); assert.match(a,/^node_[a-f0-9]{24}$/);
});

test('screen identity canonicalizes query order', () => {
  const a=screenCaptureId({projectId:'p',route:'/x?b=2&a=1',viewport:{width:100,height:200}});
  const b=screenCaptureId({projectId:'p',route:'/x?a=1&b=2',viewport:{width:100,height:200}});
  assert.equal(a,b); assert.equal(canonicalRoute('/x?b=2&a=1'),'/x?a=1&b=2');
});

test('identity scrub removes secret-like fields', () => {
  const v=sanitizeIdentity({id:'ok',password:'x',nested:{authToken:'y',role:'button'},value:'private'});
  assert.equal(v.id,'ok'); assert.equal(v.password,undefined); assert.equal(v.nested.authToken,undefined); assert.equal(v.value,undefined);
});
