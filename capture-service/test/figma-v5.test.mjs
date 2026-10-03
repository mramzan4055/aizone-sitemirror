import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { packSmfigBundle, unpackSmfigBundle } from '../src/figma/bundle.mjs';
import { stableId, screenCaptureId, nodeCaptureId, canonicalRoute } from '../src/figma/stable-id.mjs';
import { planFieldMerge, MERGE_MODES } from '../src/figma/reimport-plan.mjs';
import { assertSupportedImageScaleMode, FIGMA_CAPABILITIES_2026_10_02 } from '../src/figma/capabilities.mjs';
import { validateSmfigV2 } from '../src/figma/validate-ir.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const fixture = () => ({
  format:'SITEMIRROR_FIGMA', version:2, engineVersion:'5.0.0', projectId:'p-1', captureRevision:1,
  createdAt:'2026-10-02T00:00:00.000Z', environment:{browser:'fixture'}, settings:{fidelityProfile:'BALANCED'}, tokens:{}, assets:{}, diagnostics:[],
  screens:[{captureId:'screen_111111111111111111111111',route:'/',theme:'default',state:'default',viewport:{width:1440,height:900,dpr:1},root:{
    captureId:'node_aaaaaaaaaaaaaaaaaaaaaaaa',kind:'FRAME',name:'Page',source:{tag:'body',sourceIdentity:{semanticPath:'body'}},geometry:{x:0,y:0,width:1440,height:900},stacking:{},layout:{web:{display:'block'},figmaHint:{}},sizing:{horizontal:'FIXED',vertical:'FIXED'},paints:[{type:'SOLID',color:'#fff'}],borders:{},effects:[],transform:{},clip:{},text:null,media:null,states:[],interactions:[],motion:[],design:{},qa:{},children:[]
  }}]
});

test('SMFIG v2 fixture validates in integrated V5 tree', () => {
  const r = validateSmfigV2(fixture());
  assert.equal(r.ok, true, JSON.stringify(r.errors));
});

test('SMFIG bundle is deterministic and asset-hash checked', () => {
  const doc = fixture();
  const assets = { a:{mime:'image/png',bytes:Buffer.from([1,2,3,4])} };
  const a = packSmfigBundle(doc, assets), b = packSmfigBundle(doc, assets);
  assert.deepEqual(a,b);
  const unpacked = unpackSmfigBundle(a);
  assert.equal(unpacked.document.projectId,'p-1');
  assert.deepEqual([...unpacked.assets.a.bytes],[1,2,3,4]);
  const bad = Buffer.from(a); bad[bad.length-1] ^= 1;
  assert.throws(() => unpackSmfigBundle(bad), /hash mismatch/);
});

test('stable screen/node ids survive recapture revisions when lineage projectId is preserved', () => {
  const ctx={projectId:'stable-project',route:'/services?b=2&a=1',viewport:{width:1440,height:900,dpr:1},theme:'default',state:'default'};
  assert.equal(canonicalRoute('/services?b=2&a=1'),'/services?a=1&b=2');
  const s1=screenCaptureId(ctx), s2=screenCaptureId({...ctx,captureRevision:99});
  assert.equal(s1,s2);
  assert.equal(nodeCaptureId({projectId:'stable-project',screenContext:{route:'/services?a=1&b=2',viewport:ctx.viewport,theme:'default',state:'default'},sourceIdentity:{tag:'button',semanticPath:'body>button:1'}}),nodeCaptureId({projectId:'stable-project',screenContext:{route:'/services?a=1&b=2',viewport:ctx.viewport,theme:'default',state:'default'},sourceIdentity:{tag:'button',semanticPath:'body>button:1'}}));
});

test('every production stable-id prefix uses the protocol-safe alphabet', () => {
  assert.match(stableId('component_prop',{path:[0],type:'TEXT'}), /^component_prop_[a-f0-9]{24}$/);
  assert.throws(() => stableId('component-prop',{x:1}), /Invalid stable ID prefix/);
  const compiler=fs.readFileSync(path.join(root,'capture-service/src/figma/compiler.mjs'),'utf8');
  for (const match of compiler.matchAll(/stableId\('([^']+)'/g)) assert.match(match[1], /^[a-z][a-z0-9_]*$/i, match[1]);
});

test('Smart re-import planner preserves user-only edits and flags true conflicts', () => {
  assert.equal(planFieldMerge({base:'A',current:'B',incoming:'A',mode:MERGE_MODES.SMART}).action,'PRESERVE_USER');
  const c=planFieldMerge({base:'A',current:'B',incoming:'C',mode:MERGE_MODES.SMART});
  assert.equal(c.action,'CONFLICT'); assert.equal(c.conflict,true);
  assert.equal(planFieldMerge({base:'A',current:'B',incoming:'C',mode:MERGE_MODES.STRICT}).action,'APPLY_SOURCE');
});

test('current capability contract includes Grid, Slots, variable fonts and forbids STRETCH', () => {
  assert.equal(FIGMA_CAPABILITIES_2026_10_02.nativeGrid,true);
  assert.equal(FIGMA_CAPABILITIES_2026_10_02.slots,true);
  assert.equal(FIGMA_CAPABILITIES_2026_10_02.variableFonts,true);
  assert.throws(() => assertSupportedImageScaleMode('STRETCH'),/Unsupported/);
});

test('offline Figma manifest has zero network access', () => {
  const manifest=JSON.parse(fs.readFileSync(path.join(root,'figma-plugin/manifest.template.json'),'utf8'));
  assert.deepEqual(manifest.networkAccess.allowedDomains,['none']);
  assert.equal(manifest.documentAccess,'dynamic-page');
});

test('offline importer contains bounded streaming, Smart Update, Grid, variants and Slots paths', () => {
  const code=fs.readFileSync(path.join(root,'figma-plugin/code.js'),'utf8');
  for(const needle of ['IMPORT_BEGIN','ASSET_CHUNK','sitemirrorBaseSource','sitemirrorBaseFigma','sitemirrorActiveProjectSection','sitemirrorDesignSystem',"layoutMode='GRID'",'combineAsVariants',"'SLOT'",'createVariableCollection','setReactionsAsync']) assert.ok(code.includes(needle), needle);
  assert.equal(/scaleMode\s*:\s*['\"]STRETCH/i.test(code),false);
});

test('capture compiler is wired to reference screenshots and local Figma plugin packaging', () => {
  const code=fs.readFileSync(path.join(root,'capture-service/src/figma/compiler.mjs'),'utf8');
  assert.ok(code.includes('hydrateReferenceScreenshots'));
  assert.ok(code.includes('figma-plugin-offline.zip'));
  assert.ok(code.includes('figma-reimport-base.json'));
  assert.ok(code.includes('FIGMA_PLUGIN_ID'));
  assert.ok(code.includes('ONE_TIME_FIGMA_PLUGIN_ID_REQUIRED'));
  assert.ok(code.includes('manifest.template.json'));
  assert.ok(code.includes('buildFigmaImportGuide'));
  assert.ok(code.includes('pluginReady'));
  assert.ok(code.includes('prepare-manifest.mjs'));
  assert.ok(code.includes('SETUP_PLUGIN_ID.cmd'));
});

test('SMFIG validator enforces protocol budgets, safe URLs, hashes and no STRETCH', () => {
  const bad = fixture();
  bad.captureRevision = 0;
  bad.screens[0].root.paints = [{ type:'IMAGE', fit:'STRETCH' }];
  bad.screens[0].root.interactions = [{ action:'OPEN_URL', url:'javascript:alert(1)' }];
  bad.assets = { bad:{ byteLength:4, sha256:'nope', mime:'image/png' } };
  const r = validateSmfigV2(bad);
  assert.equal(r.ok, false);
  assert.ok(r.errors.some(x => x.includes('captureRevision')));
  assert.ok(r.errors.some(x => x.includes('STRETCH')));
  assert.ok(r.errors.some(x => x.includes('unsafe external URL')));
  assert.ok(r.errors.some(x => x.includes('invalid id')));
  const tinyBudget = validateSmfigV2(fixture(), { limits:{ maxJsonBytes:32 } });
  assert.equal(tinyBudget.ok, false);
  assert.ok(tinyBudget.errors.some(x => x.includes('JSON byte limit')));
});

test('V5 production importer includes move-safe Smart merge, source-delete conflicts, integrity hashing and rich text/token paths', () => {
  const code=fs.readFileSync(path.join(root,'figma-plugin/code.js'),'utf8');
  const ui=fs.readFileSync(path.join(root,'figma-plugin/ui.html'),'utf8');
  for(const needle of ['moved.parent !== node','sitemirrorDeletedInSource','MERGE_FIELDS','rasterFallbackAssetRef','textWrapStyle','textTruncation','setRangeListOptions','addMode','createVariableAlias','setExplicitVariableModeForCollection','componentPropertyReferences','characters:propName','safeSvgForImport','safeAssetMime','invalid SHA-256']) assert.ok(code.includes(needle), needle);
  for(const needle of ['crypto.subtle.digest','Asset hash mismatch','hashesVerified']) assert.ok(ui.includes(needle), needle);
});

test('capture truth and compiler include raster fallback, sizing inference, grid auto flow and token modes', () => {
  const truth=fs.readFileSync(path.join(root,'capture-service/src/figma/truth.mjs'),'utf8');
  const compiler=fs.readFileSync(path.join(root,'capture-service/src/figma/compiler.mjs'),'utf8');
  for(const needle of ['rasterFallbackRef','rasterFallbackImage',"horizontal = 'FILL'",'autoFlow:cs.gridAutoFlow','IFRAME','LAYER_BLUR']) assert.ok(truth.includes(needle), needle);
  for(const needle of ['values:Object.fromEntries','modeCount','rasterFallbackAssetRef','inferComponentProperties']) assert.ok(compiler.includes(needle), needle);
});
