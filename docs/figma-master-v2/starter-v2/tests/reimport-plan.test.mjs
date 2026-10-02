import test from 'node:test'; import assert from 'node:assert/strict';
import { planFieldMerge, planNodeUpdate, MERGE_MODES } from '../src/shared/reimport-plan.mjs';

test('smart mode applies source-only change',()=>assert.equal(planFieldMerge({base:1,current:1,incoming:2}).action,'APPLY_SOURCE'));
test('smart mode preserves user-only change',()=>assert.equal(planFieldMerge({base:1,current:2,incoming:1}).action,'PRESERVE_USER'));
test('smart mode reports conflicting change',()=>{const p=planFieldMerge({base:1,current:2,incoming:3});assert.equal(p.action,'CONFLICT');assert.equal(p.conflict,true)});
test('strict mode source wins conflict',()=>assert.equal(planFieldMerge({base:1,current:2,incoming:3,mode:MERGE_MODES.STRICT}).action,'APPLY_SOURCE'));
test('node planner reports only conflicting fields',()=>{const r=planNodeUpdate({base:{style:{x:1},text:'a'},current:{style:{x:2},text:'a'},incoming:{style:{x:3},text:'b'},managedFields:['style.x','text']});assert.deepEqual(r.conflicts,['style.x']);assert.equal(r.fields.text.action,'APPLY_SOURCE')});
