import test from 'node:test';
import assert from 'node:assert/strict';
import { formatHtmlReadable } from '../src/format.mjs';

test('readable HTML formatter creates structural lines without splitting inline text runs', () => {
  const input='<!DOCTYPE html><html><head><style>.x{display:block}</style></head><body><main><div><span>A</span><span>B</span></div><section><p>Hello <strong>world</strong>.</p></section></main><script>const x="<div>";</script></body></html>';
  const out=formatHtmlReadable(input);
  assert.ok(out.split('\n').length > 6);
  assert.ok(out.includes('<span>A</span><span>B</span>'));
  assert.ok(out.includes('<p>Hello <strong>world</strong>.</p>'));
  assert.ok(out.includes('<script>const x="<div>";</script>'));
});
