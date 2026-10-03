import test from 'node:test'; import assert from 'node:assert/strict';
import { summarizeFidelity, geometryDelta } from '../src/shared/fidelity-metrics.mjs';
test('computes visible raster and editable text percentages',()=>{const r=summarizeFidelity([{width:10,height:10,classification:'NATIVE_EXACT',textChars:10,editableTextChars:10},{width:10,height:10,classification:'RASTER_FALLBACK',textChars:10,editableTextChars:0,fontSubstitutions:1}]);assert.equal(r.rasterAreaPct,50);assert.equal(r.editableTextPct,50);assert.equal(r.fontSubstitutions,1)});
test('geometry delta separates max/mean',()=>{const d=geometryDelta({x:0,y:0,width:100,height:100},{x:1,y:0,width:102,height:100});assert.equal(d.max,2);assert.equal(d.mean,.75)});
