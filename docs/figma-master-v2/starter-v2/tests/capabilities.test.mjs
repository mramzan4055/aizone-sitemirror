import test from 'node:test'; import assert from 'node:assert/strict';
import { FIGMA_CAPABILITIES_2026_10_02, assertSupportedImageScaleMode } from '../src/shared/capabilities.mjs';
test('capability snapshot contains current high-value features',()=>{assert.equal(FIGMA_CAPABILITIES_2026_10_02.verticalAutoLayoutWrap,true);assert.ok(FIGMA_CAPABILITIES_2026_10_02.componentProperties.includes('SLOT'));assert.equal(FIGMA_CAPABILITIES_2026_10_02.variableFonts,true)});
test('invalid historical STRETCH image mode is rejected',()=>{assert.throws(()=>assertSupportedImageScaleMode('STRETCH'),/Unsupported/);assert.equal(assertSupportedImageScaleMode('FILL'),'FILL')});
