import { test } from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { createPolicy, publicIP, normalize, inScope, safeFetch, sameSite, pageKey } from '../src/security.mjs';
import { outputPath, inside } from '../src/paths.mjs';

test('private, reserved, metadata and IPv4-mapped IPv6 ranges are blocked', async () => {
  for (const ip of ['127.0.0.1', '10.1.2.3', '172.16.0.2', '192.168.1.3', '169.254.169.254', '0.0.0.0', '100.64.0.1', '224.0.0.1', '::1', 'fc00::1', 'fe80::1', '::ffff:127.0.0.1', '2001:db8::1']) assert.equal(publicIP(ip), false, ip);
  assert.equal(publicIP('8.8.8.8'), true);
  const validate = createPolicy();
  for (const url of ['http://127.1', 'http://2130706433', 'http://0x7f000001', 'http://localhost', 'http://[::ffff:127.0.0.1]', 'http://169.254.169.254', 'http://10.0.0.1', 'http://example.com:8080', 'http://router.lan']) await assert.rejects(() => validate(url), url);
});

test('protocols, credentials, unsafe paths and scope are rejected', () => {
  for (const raw of ['file:///etc/passwd', 'ftp://example.com', 'http://user:pass@example.com', 'javascript:alert(1)']) assert.throws(() => normalize(raw), raw);
  const s = { include: [], exclude: ['/blog*'], subdomains: false };
  assert.equal(inScope('https://example.com/about', 'https://example.com/', s), true);
  for (const url of ['https://evil.example.com/', 'https://example.com/blog/post', 'https://example.com/logout', 'https://example.com/?add-to-cart=1', 'https://example.com/brochure.pdf', 'https://notexample.com/']) assert.equal(inScope(url, 'https://example.com/', s), false, url);
});

test('bare domains are accepted and normalised', () => {
  assert.equal(normalize('Example.com'), 'https://example.com/');
  assert.equal(normalize('  www.example.com/about  '), 'https://www.example.com/about');
  assert.equal(normalize('http://example.com/#top'), 'http://example.com/');
  assert.throws(() => normalize(''), /Enter a website URL/);
});

test('www and http/https variants are the same site (v1 blocked every redirected capture)', () => {
  const root = 'https://www.example.com/';
  assert.equal(sameSite('http://example.com/about', root), true);
  assert.equal(sameSite('https://example.com/', root), true);
  assert.equal(sameSite('https://shop.example.com/', root), false);
  assert.equal(sameSite('https://shop.example.com/', root, { subdomains: true }), true);
  assert.equal(sameSite('https://example.com:8443/', root), false);
  assert.equal(inScope('http://example.com/services/', root, {}), true);
  assert.equal(pageKey('https://www.example.com/about/'), pageKey('http://example.com/about'));
  assert.equal(pageKey('https://example.com/about.html'), pageKey('https://example.com/about/'));
  assert.notEqual(pageKey('https://example.com/a?x=1'), pageKey('https://example.com/a?x=2'));
  assert.equal(pageKey('https://example.com/a?utm_source=x&x=1'), pageKey('https://www.example.com/a/?x=1'));
  assert.equal(pageKey('https://example.com/a?b=2&a=1'), pageKey('https://example.com/a?a=1&b=2'));
});

test('include filters never block the start page from being scanned', () => {
  const s = { include: ['/services*'], exclude: [] };
  assert.equal(inScope('https://example.com/', 'https://example.com/', s), false);
  assert.equal(inScope('https://example.com/', 'https://example.com/', { subdomains: false }), true);
});

test('meaningful queries, anchors and output collisions are handled consistently', () => {
  assert.equal(normalize('/page?lang=ur#hero', 'https://example.com/'), 'https://example.com/page?lang=ur');
  const a = outputPath('https://example.com/page?q=1', 'https://example.com/'), b = outputPath('https://example.com/page?q=2', 'https://example.com/');
  assert.notEqual(a, b);
  assert.equal(a, 'page/__query/q-1/index.html');
  assert.equal(outputPath('https://example.com/about/', 'https://example.com/'), 'about/index.html');
  assert.equal(outputPath('https://example.com/services/web-design/', 'https://example.com/'), 'services/web-design/index.html');
  assert.equal(outputPath('https://www.example.com/', 'https://example.com/'), 'index.html');
  assert.throws(() => inside('/tmp/root', '../secret'));
  assert.equal(inside('/tmp/root', 'about/index.html'), '/tmp/root/about/index.html');
});

test('every redirect is revalidated and response limits are enforced', async () => {
  const s = http.createServer((req, res) => {
    if (req.url === '/redirect') { res.writeHead(302, { location: 'http://169.254.169.254/latest/meta-data' }); res.end(); }
    else if (req.url === '/loop') { res.writeHead(302, { location: '/loop' }); res.end(); }
    else res.end('x'.repeat(4096));
  });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  const origin = `http://127.0.0.1:${s.address().port}`;
  try {
    const validate = createPolicy(origin);
    await assert.rejects(() => safeFetch(origin + '/redirect', { validate }), /blocked/i);
    await assert.rejects(() => safeFetch(origin + '/loop', { validate }), /loop/i);
    await assert.rejects(() => safeFetch(origin + '/large', { validate, maxBytes: 32 }), /limit/i);
  } finally {
    await new Promise(r => s.close(r));
  }
});
