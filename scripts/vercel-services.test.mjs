import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {GET,POST} from '../app/api/engine/[...path]/route.ts';

const repo = new URL('../', import.meta.url);
const config = JSON.parse(readFileSync(new URL('../vercel.json', import.meta.url), 'utf8'));

async function withProxyEnvironment(vars, callback) {
  const names = ['CAPTURE_SERVICE_URL', 'CAPTURE_API_URL', 'CAPTURE_API_KEY', 'VERCEL'];
  const old = Object.fromEntries(names.map(name => [name, process.env[name]]));
  const originalFetch = globalThis.fetch;
  try {
    for (const name of names) delete process.env[name];
    Object.assign(process.env, vars);
    return await callback();
  } finally {
    globalThis.fetch = originalFetch;
    for (const name of names) old[name] === undefined ? delete process.env[name] : (process.env[name] = old[name]);
  }
}

function context(...path) {return {params:Promise.resolve({path})};}

// The only top-level rewrite is to the app, so /api/engine stays in Next's proxy.
test('Vercel config: private capture backend, caller-side binding and valid container entrypoint', () => {
  assert.equal(config.services.app.root, '.');
  assert.equal(config.services.app.framework, 'nextjs');
  assert.deepEqual(config.services.app.bindings, [{type:'service',service:'capture-service',format:'url',env:'CAPTURE_SERVICE_URL'}]);
  assert.equal(config.services['capture-service'].runtime, 'container');
  assert.equal(config.services['capture-service'].entrypoint, 'Dockerfile.vercel');
  assert.ok(readFileSync(new URL('../capture-service/Dockerfile.vercel', import.meta.url),'utf8').includes('CAPTURE_READ_ONLY=true'));
  assert.deepEqual(config.rewrites, [{source:'/(.*)',destination:{service:'app'}}]);
  assert.ok(!readFileSync(new URL('../.env.example', import.meta.url),'utf8').split('\n').some(s=>/^CAPTURE_SERVICE_URL=/.test(s)));
});

test('unconfigured health does not leak internals or try localhost', async () => {
  await withProxyEnvironment({}, async () => {
    globalThis.fetch = () => {throw Error('Unexpected fetch')};
    const res = await GET(new Request('https://example.org/api/engine/health'), context('health'));
    assert.equal(res.status, 200);
    const h = await res.json();
    assert.equal(h.connected,false);
  });
});

test('bound capture URL takes precedence over legacy URL and preserves query/secret', async () => {
  await withProxyEnvironment({CAPTURE_SERVICE_URL:'https://internal-service.example/',CAPTURE_API_URL:'https://external.example/',CAPTURE_API_KEY:'test-secret'},async()=>{
    let captured;
    globalThis.fetch=async(url,init)=>{
      captured={url:String(url),method:init.method,auth:init.headers.Authorization};
      return Response.json({projects:[]});
    };
    const res=await GET(new Request('https://app.example/api/engine/projects?limit=3'),context('projects'));
    assert.equal(res.status,200);
    assert.deepEqual(captured,{url:'https://internal-service.example/api/projects?limit=3',method:'GET',auth:'Bearer test-secret'});
    assert.deepEqual(await res.json(),{projects:[]});
  });
});

test('POST from foreign Origin is rejected without proxying', async () => {
  await withProxyEnvironment({CAPTURE_SERVICE_URL:'https://internal.example/',CAPTURE_API_KEY:'test-secret'},async()=>{
    globalThis.fetch=()=>{throw Error('Unexpected fetch')};
    const res=await POST(new Request('https://app.example/api/engine/projects',{method:'POST',headers:{origin:'https://evil.example'},body:'{}'}),context('projects'));
    assert.equal(res.status,403);
  });
});

test('bound service cannot serve captured HTML on the dashboard origin', async () => {
  await withProxyEnvironment({CAPTURE_SERVICE_URL:'https://internal.example/',CAPTURE_API_KEY:'test-secret'},async()=>{
    globalThis.fetch=()=>{throw Error('Unexpected fetch')};
    const res=await GET(new Request('https://app.example/api/engine/p/abc/abc123/index.html'),context('p','abc','abc123','index.html'));
    assert.equal(res.status,503);
  });
});

test('POST projects is forwarded through app, not exposed as a public service route', async () => {
  await withProxyEnvironment({CAPTURE_SERVICE_URL:'https://internal.example/',CAPTURE_API_KEY:'secret'},async()=>{
    let seen;
    globalThis.fetch=async(url, init)=>{seen={url:String(url),method:init.method,body:init.body};return Response.json({ok:true},{status:201})};
    const body=JSON.stringify({url:'https://example.com',permission:true});
    const res=await POST(new Request('https://app.example/api/engine/projects',{method:'POST',headers:{origin:'https://app.example'},body}),context('projects'));
    assert.equal(res.status,201);
    assert.deepEqual(seen,{url:'https://internal.example/api/projects',method:'POST',body});
  });
});


test('forged forwarded host never bypasses POST origin protection', async () => {
  await withProxyEnvironment({CAPTURE_SERVICE_URL:'https://internal.example/',CAPTURE_API_KEY:'test-secret'},async()=>{
    globalThis.fetch=()=>{throw Error('Unexpected fetch')};
    const res=await POST(new Request('https://app.example/api/engine/projects',{
      method:'POST',headers:{origin:'https://evil.example','x-forwarded-host':'evil.example',host:'evil.example'},body:'{}'
    }),context('projects'));
    assert.equal(res.status,403);
  });
});

test('unknown capture route is rejected without invoking internal service', async () => {
  await withProxyEnvironment({CAPTURE_SERVICE_URL:'https://internal.example/',CAPTURE_API_KEY:'test-secret'},async()=>{
    globalThis.fetch=()=>{throw Error('Unexpected fetch')};
    const res=await GET(new Request('https://app.example/api/engine/admin'),context('admin'));
    assert.equal(res.status,404);
  });
});

test('backend redirect is not followed or exposed', async () => {
  await withProxyEnvironment({CAPTURE_SERVICE_URL:'https://internal.example/',CAPTURE_API_KEY:'test-secret'},async()=>{
    globalThis.fetch=async()=>new Response(null,{status:302,headers:{Location:'https://evil.example'}});
    const res=await GET(new Request('https://app.example/api/engine/health'),context('health'));
    assert.equal(res.status,502);
    assert.equal(res.headers.get('Location'),null);
  });
});

test('bound API does not expose preview listener and rejects oversized writes', async () => {
  await withProxyEnvironment({CAPTURE_SERVICE_URL:'https://internal.example/',CAPTURE_API_KEY:'test-secret'},async()=>{
    globalThis.fetch=()=>{throw Error('Unexpected fetch')};
    const preview=await GET(new Request('https://app.example/api/engine/p/a1/a2/index.html'),context('p','a1','a2','index.html'));
    assert.equal(preview.status,503);
    const post=await POST(new Request('https://app.example/api/engine/projects',{
      method:'POST',headers:{origin:'https://app.example'},body:'x'.repeat(65537)
    }),context('projects'));
    assert.equal(post.status,413);
  });
});
