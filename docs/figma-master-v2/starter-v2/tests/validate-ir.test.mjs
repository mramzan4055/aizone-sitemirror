import test from 'node:test'; import assert from 'node:assert/strict'; import fs from 'node:fs';
import { validateSmfigV2 } from '../src/shared/validate-ir.mjs';
const fixture=JSON.parse(fs.readFileSync(new URL('../examples/minimal.smfig.json',import.meta.url),'utf8'));

test('valid fixture passes',()=>{const r=validateSmfigV2(fixture);assert.equal(r.ok,true,JSON.stringify(r.errors));assert.equal(r.nodeCount,2)});
test('duplicate capture id fails',()=>{const d=structuredClone(fixture);d.screens[0].root.children.push(structuredClone(d.screens[0].root.children[0]));const r=validateSmfigV2(d);assert.equal(r.ok,false);assert.match(r.errors.join('\n'),/duplicate node captureId/)});
test('unsafe interaction scheme is warned',()=>{const d=structuredClone(fixture);d.screens[0].root.interactions=[{action:'OPEN_URL',url:'javascript:alert(1)'}];const r=validateSmfigV2(d);assert.equal(r.ok,true);assert.match(r.warnings.join('\n'),/scheme/)});
