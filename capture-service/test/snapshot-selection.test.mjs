import test from 'node:test';
import assert from 'node:assert/strict';
import { chooseCanonicalSnapshot } from '../src/snapshot-selection.mjs';

const row=(viewport,textLength,sections=10,images=50)=>({viewport,file:`${viewport}.html`,text:'x'.repeat(textLength),metrics:{textLength,sections,images,svgs:5,hero:{textLength:120}}});

test('canonical snapshot keeps the preferred viewport when completeness is equivalent', () => {
  const chosen=chooseCanonicalSnapshot([row('desktop',4000),row('tablet',4200),row('mobile',4100)],'desktop');
  assert.equal(chosen.viewport,'desktop');
});

test('canonical snapshot switches when another viewport materially contains more rendered content', () => {
  const chosen=chooseCanonicalSnapshot([row('desktop',2557,10,71),row('tablet',4716,11,75),row('mobile',4489,11,75)],'desktop');
  assert.equal(chosen.viewport,'tablet');
});
