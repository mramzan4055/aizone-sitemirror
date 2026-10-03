import test from 'node:test'; import assert from 'node:assert/strict';
import { buildCssVariableGraph, detectVariableCycles, inferRepeatedTokens } from '../src/shared/token-inference.mjs';

test('builds alias graph and detects cycles',()=>{const g=buildCssVariableGraph({'--a':'var(--b)','--b':'var(--a)','--c':'#fff'});assert.deepEqual(g['--a'].refs,['--b']);assert.equal(detectVariableCycles(g).length,1)});
test('repeated literals become suggestions only after threshold',()=>{const t=inferRepeatedTokens([{value:'16px'},{value:'16px'},{value:'16px'},{value:'8px'}]);assert.equal(t.length,1);assert.equal(t[0].value,'16px');assert.equal(t[0].status,'SUGGESTED')});
