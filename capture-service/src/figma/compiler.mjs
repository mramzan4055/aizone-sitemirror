import fs from 'node:fs/promises';
import path from 'node:path';
import JSZip from 'jszip';
import { packSmfigBundle } from './bundle.mjs';
import { validateSmfigV2 } from './validate-ir.mjs';
import { buildCssVariableGraph, detectVariableCycles, inferRepeatedTokens } from './token-inference.mjs';
import { summarizeFidelity } from './fidelity-metrics.mjs';
import { stableId, sha256Hex } from './stable-id.mjs';
import { stableStringify } from './canonical.mjs';
import { walkDesignNodes, collectAssetUrls } from './truth.mjs';
import { sanitizeSvg } from './svg-sanitize.mjs';
import { hash as pathHash } from '../paths.mjs';

const MANAGED_FIELDS = ['geometry','layout','sizing','paints','borders','effects','transform','clip','text','media','interactions','motion'];

export async function compileFigmaArtifacts(job, { dir, engineVersion = '5.5.0', pluginDir } = {}) {
  const figmaDir = path.join(dir, 'figma');
  await fs.mkdir(figmaDir, { recursive: true });
  const screens = [];
  for (const p of job.pages || []) {
    if (p.status !== 'captured' || !p.selected) continue;
    for (const v of job.settings?.viewports || []) {
      const screen = p.designTruthByViewport?.[v];
      if (screen?.root) screens.push(screen);
      for (const s of p.designStateTruth || []) if (s.viewport === v && s.screen?.root) screens.push(s.screen);
    }
  }
  if (!screens.length) throw new Error('No design-truth screens were captured.');

  const diagnostics = [];
  for (const s of screens) diagnostics.push(...(s.diagnostics || []).map(d => ({ ...d, screenCaptureId:s.captureId, route:s.route })));
  const featureSettings = {
    fidelityProfile:job.figma?.fidelityProfile || 'BALANCED', components:job.figma?.components || 'SUGGESTED', tokens:job.figma?.tokens || 'CSS_AND_INFERRED', interactions:job.figma?.interactions || 'SAFE', motion:job.figma?.motion || 'SAFE'
  };
  const variables = collectVariables(screens, featureSettings.tokens);
  const components = featureSettings.components === 'OFF' ? { groups:[], variants:[] } : inferComponents(screens);
  const typography = inferTypography(screens);
  const responsive = inferResponsiveGroups(screens);
  applyFeaturePolicy(screens, featureSettings);
  const assets = await hydrateAssets(job, dir, screens, diagnostics);
  await hydrateReferenceScreenshots(job, dir, screens, assets, diagnostics);
  bindAssetRefs(screens, assets.byUrl, diagnostics);
  annotateComponents(screens, components);

  const fidelityRecords = [];
  for (const s of screens) walkDesignNodes(s, n => fidelityRecords.push({
    width:n.geometry?.width, height:n.geometry?.height, visible:n.qa?.visible !== false,
    classification:n.qa?.classification || 'UNKNOWN',
    textChars:n.text?.characters?.length || 0,
    editableTextChars:n.kind === 'TEXT' ? n.text?.characters?.length || 0 : 0,
    vectorCount:n.kind === 'VECTOR' ? 1 : 0,
    fontSubstitutions:0,
  }));
  const fidelity = summarizeFidelity(fidelityRecords);
  const comparisons = job.comparisons || [];
  const maxPixelDifference = comparisons.reduce((m,c) => Math.max(m, Number(c.difference || 0)), 0);

  const document = {
    format:'SITEMIRROR_FIGMA', version:2, engineVersion,
    projectId:String(job.figma?.projectId || job.id), captureRevision:Number(job.figma?.captureRevision || 1),
    createdAt:new Date(job.finishedAt || Date.now()).toISOString(),
    environment:{ browser:job.browser || null, sourceUrl:job.url, capturedFrom:job.root || job.url, userAgentProfile:'SiteMirror rendered-browser capture' },
    settings:{
      ...featureSettings,
      sourceCapture:{ viewports:job.settings?.viewports || [], dimensions:job.settings?.dimensions || {}, scripts:job.settings?.scripts || 'adaptive', settleMs:job.settings?.settleMs || 0 }
    },
    tokens:variables,
    designSystem:{ components, typography, responsive },
    assets:Object.fromEntries(Object.entries(assets.meta).map(([id,a]) => [id,{ ...a, bytes:undefined }])),
    screens:screens.map(stripCaptureHelpers),
    qa:{ ...fidelity, maxPixelDifference, comparisons:comparisons.length, sourceWarnings:(job.issues || []).filter(i => i.severity === 'warning').length },
    diagnostics,
  };
  const validation = validateSmfigV2(document);
  if (!validation.ok) throw new Error(`SMFIG v2 validation failed: ${validation.errors.slice(0, 8).join('; ')}`);
  for (const warning of validation.warnings) diagnostics.push({ type:'protocol', severity:'warning', message:warning });

  const bundleAssets = Object.fromEntries(Object.entries(assets.meta).map(([id,meta]) => [id,{ mime:meta.mime, bytes:assets.bytes[id] }]));
  const bundle = packSmfigBundle(document, bundleAssets);
  await fs.writeFile(path.join(figmaDir, 'design.smfig'), bundle);
  await fs.writeFile(path.join(figmaDir, 'design.smfig.json'), JSON.stringify(document, null, 2));
  const base = createReimportBase(document);
  await fs.writeFile(path.join(figmaDir, 'figma-reimport-base.json'), JSON.stringify(base, null, 2));

  const pluginId = normalizeFigmaPluginId(process.env.FIGMA_PLUGIN_ID);
  const report = buildImportReport(document, validation, assets, components, typography, responsive, { pluginId });
  await fs.writeFile(path.join(figmaDir, 'figma-import-report.json'), JSON.stringify(report, null, 2));
  if (pluginDir) await packagePlugin(pluginDir, path.join(figmaDir, 'figma-plugin-offline.zip'), { pluginId });
  const importGuide = buildFigmaImportGuide({ pluginId });
  await fs.writeFile(path.join(figmaDir, 'figma-import-guide.md'), importGuide);
  // Figma's native .fig format is proprietary. SiteMirror therefore ships an official
  // Plugin-API importer plus SMFIG instead of pretending SMFIG is directly uploadable as .fig.
  const figmaPackage = new JSZip();
  figmaPackage.file('README.md', importGuide);
  for (const name of ['design.smfig','design.smfig.json','figma-import-report.json','figma-reimport-base.json','figma-import-guide.md']) {
    figmaPackage.file(name, await fs.readFile(path.join(figmaDir, name)));
  }
  try { figmaPackage.file('figma-plugin-offline.zip', await fs.readFile(path.join(figmaDir, 'figma-plugin-offline.zip'))); } catch { /* optional in compiler-only tests */ }
  await fs.writeFile(path.join(figmaDir, 'figma-package.zip'), await figmaPackage.generateAsync({ type:'nodebuffer', compression:'DEFLATE', compressionOptions:{ level:6 } }));
  job.figma = {
    ...(job.figma || {}), projectId:document.projectId, captureRevision:document.captureRevision,
    status: diagnostics.some(d => d.severity === 'error') ? 'ready_with_warnings' : 'ready',
    screens:document.screens.length, nodes:validation.nodeCount, assets:Object.keys(document.assets).length,
    components:components.groups.length, variables:variables.summary.variableCount, typographyStyles:typography.styles.length,
    fidelity, maxPixelDifference, pluginReady:!!pluginId, pluginSetup:pluginId?'ready':'requires_one_time_figma_plugin_id',
  };
  return { document, report, validation, paths:{ bundle:'figma/design.smfig', package:'figma/figma-package.zip', debug:'figma/design.smfig.json', report:'figma/figma-import-report.json', plugin:'figma/figma-plugin-offline.zip', base:'figma/figma-reimport-base.json', guide:'figma/figma-import-guide.md' } };
}

function stripCaptureHelpers(screen) {
  const clone = JSON.parse(JSON.stringify(screen));
  delete clone.cssVariables; delete clone.literals; delete clone.diagnostics; delete clone.nodeCount;
  const walk = n => {
    if (!n) return;
    if (n.media) delete n.media.fallbackImage;
    if (n.qa) { delete n.qa.rasterFallbackImage; delete n.qa.rasterFallbackRef; }
    for (const c of n.children || []) walk(c);
  };
  walk(clone.root);
  return clone;
}

function collectVariables(screens, mode = 'CSS_AND_INFERRED') {
  const modes = [...new Set(screens.map(s => String(s.theme || 'default')).filter(Boolean))];
  if (!modes.includes('default')) modes.unshift('default');
  const byName = new Map();
  const allLiterals = [];
  for (const s of screens) {
    const modeName = String(s.theme || 'default');
    for (const [name,value] of Object.entries(s.cssVariables || {})) {
      const row = byName.get(name) || { name, values:{} };
      row.values[modeName] ??= value;
      row.raw ??= value;
      byName.set(name,row);
    }
    allLiterals.push(...(s.literals || []));
  }
  if (mode === 'OFF') return { authored:{}, inferred:[], cycles:[], modes, summary:{ variableCount:0, inferredCount:0, cycles:0, modeCount:modes.length } };
  const authoredRaw = Object.fromEntries([...byName].map(([name,row]) => [name,row.raw]));
  const graph = buildCssVariableGraph(authoredRaw);
  const cycles = detectVariableCycles(graph);
  const inferred = mode === 'CSS_ONLY' ? [] : inferRepeatedTokens(allLiterals, { minCount:3 });
  const values = {};
  for (const [name,node] of Object.entries(graph)) {
    const row = byName.get(name) || { values:{} };
    values[stableId('var',{name})] = {
      name, raw:node.raw, refs:node.refs, type:inferVariableType(node.raw), source:'CSS_CUSTOM_PROPERTY',
      values:Object.fromEntries(modes.map(m => [m, row.values?.[m] ?? row.raw ?? node.raw]))
    };
  }
  return { authored:values, inferred, cycles, modes, summary:{ variableCount:Object.keys(values).length, inferredCount:inferred.length, cycles:cycles.length, modeCount:modes.length } };
}

function applyFeaturePolicy(screens, settings) {
  for (const s of screens) walkDesignNodes(s, n => {
    if (settings.interactions === 'OFF') {
      n.interactions = [];
      for (const run of n.text?.runs || []) delete run.hyperlink;
    } else if (settings.interactions === 'LINKS') {
      n.interactions = (n.interactions || []).filter(x => ['NAVIGATE_ROUTE','OPEN_URL'].includes(x.action));
    }
    if (settings.motion === 'OFF') n.motion = [];
    if (n.qa?.rasterFallbackImage) {
      const profile = String(settings.fidelityProfile || 'BALANCED').toUpperCase();
      const hardFallback = ['IFRAME','CANVAS'].includes(n.media?.type);
      n.qa.useRasterFallback = profile === 'PIXEL_FIRST' || profile === 'BALANCED' || hardFallback;
      if (!n.qa.useRasterFallback && n.qa.classification === 'RASTER_FALLBACK') n.qa.classification = 'APPROXIMATED_WARNED';
    }
  });
}

function inferVariableType(v) {
  const s = String(v || '').trim();
  if (/^(#|rgb|hsl|lab|lch|oklab|oklch|color\()/i.test(s)) return 'COLOR';
  if (/^-?[\d.]+(?:px|rem|em|%|vh|vw)?$/i.test(s)) return 'FLOAT';
  if (/^(true|false)$/i.test(s)) return 'BOOLEAN';
  return 'STRING';
}

function inferComponents(screens) {
  const groups = new Map();
  for (const s of screens.filter(s => s.state === 'default')) walkDesignNodes(s, n => {
    if (n.kind !== 'FRAME' || (n.geometry?.width || 0) * (n.geometry?.height || 0) < 400) return;
    const key = n.structuralHash;
    if (!key) return;
    const arr = groups.get(key) || [];
    arr.push({ captureId:n.captureId, contentHash:n.contentHash, screenCaptureId:s.captureId, route:s.route, sourceIdentity:n.source?.sourceIdentity, node:n });
    groups.set(key, arr);
  });
  const out = [];
  for (const [structuralHash,items] of groups) {
    if (items.length < 2) continue;
    const distinct = new Set(items.map(i => i.contentHash));
    const sourceKeys = new Set(items.map(i => stableStringify(i.sourceIdentity || {})));
    const confidence = Math.min(.99, .72 + Math.log2(items.length) * .06 + (sourceKeys.size === 1 ? .08 : 0));
    const componentId = stableId('component',{structuralHash});
    const nodeSet=items.map(i=>i.node);
    const slotCandidates = inferSlots(nodeSet);
    const properties = inferComponentProperties(nodeSet);
    out.push({ id:componentId, structuralHash, count:items.length, exactContent:distinct.size === 1, confidence, status:confidence >= .84 ? 'SAFE' : 'SUGGESTED', instances:items.map(({node,...rest})=>rest), slots:slotCandidates, properties });
  }
  out.sort((a,b) => b.confidence-a.confidence || b.count-a.count);
  return { groups:out.slice(0,500), variants:inferObservedVariants(screens) };
}

function inferSlots(nodes) {
  const max = Math.min(...nodes.map(n => n.children?.length || 0));
  const slots = [];
  for (let i=0;i<max;i++) {
    const hashes = new Set(nodes.map(n => n.children?.[i]?.structuralHash || ''));
    if (hashes.size > 1) slots.push({ index:i, name:`Content ${i+1}`, confidence:Math.min(.95,.65+hashes.size*.05) });
  }
  return slots;
}

function inferComponentProperties(nodes) {
  if (!nodes.length) return [];
  const flatten = root => {
    const out=[];
    const walk=(n,path=[])=>{out.push({n,path});for(let i=0;i<(n.children||[]).length;i++)walk(n.children[i],[...path,i]);};
    walk(root); return out;
  };
  const sets=nodes.map(flatten);
  const props=[];
  const max=Math.min(...sets.map(x=>x.length));
  for(let i=0;i<max&&props.length<32;i++){
    const rows=sets.map(x=>x[i]);
    if(!rows.every(r=>r&&r.n.kind==='TEXT'&&stableStringify(r.path)===stableStringify(rows[0].path)))continue;
    const values=[...new Set(rows.map(r=>String(r.n.text?.characters||'')))];
    if(values.length<2||values.length>50)continue;
    const label=String(rows[0].n.name||`Text ${props.length+1}`).replace(/\s+/g,' ').trim().slice(0,48)||`Text ${props.length+1}`;
    props.push({id:stableId('component_prop',{path:rows[0].path,type:'TEXT'}),type:'TEXT',name:label,path:rows[0].path,defaultValue:values[0],examples:values.slice(0,8)});
  }
  return props;
}

function inferObservedVariants(screens) {
  const defaults = new Map();
  for (const s of screens.filter(s => s.state === 'default')) defaults.set(`${s.route}|${s.viewport.width}x${s.viewport.height}|${s.theme || 'default'}`, s);
  const groups = new Map();
  const indexByPath = screen => {
    const map = new Map();
    walkDesignNodes(screen, n => {
      const key = n.source?.sourceIdentity?.semanticPath;
      if (key) map.set(key, n);
    });
    return map;
  };
  for (const stateScreen of screens.filter(s => s.state !== 'default')) {
    const screenKey = `${stateScreen.route}|${stateScreen.viewport.width}x${stateScreen.viewport.height}|${stateScreen.theme || 'default'}`;
    const base = defaults.get(screenKey);
    if (!base) continue;
    const baseNodes = indexByPath(base), stateNodes = indexByPath(stateScreen);
    for (const [sourcePath, next] of stateNodes) {
      const prev = baseNodes.get(sourcePath);
      if (!prev || prev.kind !== 'FRAME' || next.kind !== 'FRAME' || prev.contentHash === next.contentHash) continue;
      const area = Number(next.geometry?.width || 0) * Number(next.geometry?.height || 0);
      if (area < 100 || area > Number(stateScreen.viewport.width || 0) * Math.max(Number(stateScreen.documentHeight || stateScreen.viewport.height || 0), Number(stateScreen.viewport.height || 0)) * .9) continue;
      const key = `${screenKey}|${sourcePath}`;
      const row = groups.get(key) || { id:stableId('variant',{key}), key, sourcePath, route:stateScreen.route, viewport:stateScreen.viewport, variants:[{ state:'default', nodeCaptureId:prev.captureId, screenCaptureId:base.captureId }] };
      row.variants.push({ state:stateScreen.state, nodeCaptureId:next.captureId, screenCaptureId:stateScreen.captureId });
      groups.set(key,row);
    }
  }
  return [...groups.values()].filter(g => g.variants.length > 1).slice(0,250);
}

function annotateComponents(screens, components) {
  const byNode = new Map();
  for (const g of components.groups) for (const i of g.instances) byNode.set(i.captureId,g);
  for (const s of screens) walkDesignNodes(s, n => {
    const g = byNode.get(n.captureId);
    if (g) n.design = { ...(n.design || {}), component:{ id:g.id, confidence:g.confidence, status:g.status, exactContent:g.exactContent, slots:g.slots, properties:g.properties } };
  });
}

function inferTypography(screens) {
  const map = new Map();
  for (const s of screens) walkDesignNodes(s,n => {
    if (n.kind !== 'TEXT' || !n.text?.characters) return;
    const base = n.text.base || {};
    const sig = stableStringify({ font:base.font, fontSize:base.fontSize, lineHeight:base.lineHeight, letterSpacing:base.letterSpacing, color:base.color, align:base.align });
    const row = map.get(sig) || { id:stableId('textstyle',{sig}), style:{ font:base.font, fontSize:base.fontSize, lineHeight:base.lineHeight, letterSpacing:base.letterSpacing, color:base.color, align:base.align }, count:0, examples:[] };
    row.count++; if (row.examples.length < 5) row.examples.push(n.captureId); map.set(sig,row);
  });
  return { styles:[...map.values()].filter(x=>x.count>=2).sort((a,b)=>b.count-a.count).slice(0,250) };
}

function inferResponsiveGroups(screens) {
  const map = new Map();
  for (const s of screens.filter(s=>s.state==='default')) {
    const key = `${s.route}|${s.theme || 'default'}`;
    const arr = map.get(key) || []; arr.push({ screenCaptureId:s.captureId, viewport:s.viewport }); map.set(key,arr);
  }
  return [...map.entries()].map(([key,variants]) => ({ id:stableId('responsive',{key}), key, variants:variants.sort((a,b)=>a.viewport.width-b.viewport.width) }));
}

async function hydrateAssets(job, dir, screens, diagnostics) {
  const wanted = new Set(collectAssetUrls(screens));
  for (const a of job.assets || []) if (/^(image|font|video)\//i.test(a.type || '')) wanted.add(a.url);
  const byUrl = {}; const meta = {}; const bytes = {};
  const known = new Map((job.assets || []).map(a => [a.url,a]));
  let total = 0;
  for (const url of wanted) {
    if (!url) continue;
    if (/^data:/i.test(url)) {
      const parsed = parseDataUrl(url);
      if (!parsed || parsed.bytes.length > 20*1024*1024) continue;
      const id = stableId('asset',{sha256:sha256Hex(parsed.bytes)});
      if (!meta[id]) { meta[id]={ id, mime:parsed.mime, byteLength:parsed.bytes.length, sha256:sha256Hex(parsed.bytes), source:'embedded' }; bytes[id]=parsed.bytes; total+=parsed.bytes.length; }
      byUrl[url]=id; continue;
    }
    const a = known.get(url) || [...known.values()].find(x => x.finalUrl === url);
    if (!a?.path || a.status !== 'downloaded') { diagnostics.push({type:'asset',severity:'warning',message:'Design asset was not available locally.',url}); continue; }
    try {
      let data = await fs.readFile(path.join(dir,'raw-assets',pathHash(a.url)));
      let mime = a.type || 'application/octet-stream';
      if (/image\/svg\+xml/i.test(mime)) data = Buffer.from(sanitizeSvg(data.toString('utf8')),'utf8');
      if (data.length > 100*1024*1024 || total + data.length > 1024*1024*1024) { diagnostics.push({type:'asset',severity:'warning',message:'Design asset skipped by bundle byte budget.',url}); continue; }
      const digest = sha256Hex(data), id = stableId('asset',{sha256:digest});
      if (!meta[id]) { meta[id]={ id,mime,byteLength:data.length,sha256:digest,sourceUrl:scrubUrl(url),localPath:a.path }; bytes[id]=data; total+=data.length; }
      byUrl[url]=id; if (a.finalUrl) byUrl[a.finalUrl]=id;
    } catch (e) { diagnostics.push({type:'asset',severity:'warning',message:`Asset hydration failed: ${String(e.message||e).slice(0,180)}`,url}); }
  }
  return { byUrl,meta,bytes,totalBytes:total };
}

async function hydrateReferenceScreenshots(job, dir, screens, assets, diagnostics) {
  const dims = job.settings?.dimensions || {};
  const viewportName = screen => Object.entries(dims).find(([,d]) => Number(d?.width) === Number(screen.viewport?.width) && Number(d?.height) === Number(screen.viewport?.height))?.[0] || null;
  const routeOf = value => {
    try { const u = new URL(String(value || ''), job.url); return `${u.pathname}${u.search}${u.hash}`; } catch { return String(value || '/'); }
  };
  for (const screen of screens) {
    const vn = viewportName(screen);
    if (!vn) continue;
    const cmp = (job.comparisons || []).find(c => routeOf(c.page) === screen.route && c.viewport === vn && String(c.state || 'default') === String(screen.state || 'default'));
    if (!cmp?.source) continue;
    try {
      const data = await fs.readFile(path.join(dir, 'screenshots', path.basename(cmp.source)));
      const digest = sha256Hex(data), id = stableId('asset',{sha256:digest});
      if (!assets.meta[id]) {
        assets.meta[id] = { id, mime:'image/png', byteLength:data.length, sha256:digest, source:'verification-reference', localPath:`screenshots/${path.basename(cmp.source)}` };
        assets.bytes[id] = data; assets.totalBytes += data.length;
      }
      screen.qa ||= {};
      screen.qa.referenceAssetRef = id;
      screen.qa.sourcePixelDifference = Number(cmp.difference || 0);
      screen.qa.sourceMissingText = Array.isArray(cmp.missingText) ? cmp.missingText.length : 0;
    } catch (e) {
      diagnostics.push({ type:'figma-qa', severity:'warning', message:`Reference screenshot could not be bundled: ${String(e.message||e).slice(0,180)}`, screenCaptureId:screen.captureId });
    }
  }
}

function parseDataUrl(url) {
  const m=String(url).match(/^data:([^;,]+)?(;base64)?,(.*)$/s); if(!m)return null;
  try { return {mime:m[1]||'application/octet-stream',bytes:m[2]?Buffer.from(m[3],'base64'):Buffer.from(decodeURIComponent(m[3]),'utf8')}; } catch { return null; }
}
function scrubUrl(url) { try { const u=new URL(url); for(const k of [...u.searchParams.keys()]) if(/token|key|secret|auth|signature|sig/i.test(k)) u.searchParams.set(k,'[redacted]'); u.username='';u.password='';return u.href; } catch { return String(url).slice(0,1000); } }

function bindAssetRefs(screens, byUrl, diagnostics) {
  for (const s of screens) walkDesignNodes(s,n => {
    for (const p of n.paints || []) if (p.url) { p.assetRef=byUrl[p.url] || null; if(!p.assetRef && !/^blob:/i.test(p.url)) diagnostics.push({type:'asset-binding',severity:'warning',message:'Paint asset is not bundled.',screenCaptureId:s.captureId,nodeCaptureId:n.captureId,url:scrubUrl(p.url)}); }
    if (n.media?.url) n.media.assetRef=byUrl[n.media.url] || null;
    if (n.media?.poster) n.media.posterAssetRef=byUrl[n.media.poster] || null;
    if (n.media?.fallbackImage) n.media.fallbackAssetRef=byUrl[n.media.fallbackImage] || null;
    if (n.qa?.rasterFallbackImage) n.qa.rasterFallbackAssetRef=byUrl[n.qa.rasterFallbackImage] || null;
  });
}

function createReimportBase(doc) {
  const screens = {};
  for (const s of doc.screens) {
    const nodes = {};
    walkDesignNodes(s,n => { nodes[n.captureId]={ contentHash:n.contentHash, structuralHash:n.structuralHash, managedFields:MANAGED_FIELDS, base:pick(n,MANAGED_FIELDS) }; });
    screens[s.captureId]={ route:s.route, viewport:s.viewport, state:s.state, nodes };
  }
  return { format:'SITEMIRROR_FIGMA_REIMPORT_BASE', version:1, projectId:doc.projectId, captureRevision:doc.captureRevision, engineVersion:doc.engineVersion, screens };
}
function pick(obj,fields){const out={};for(const f of fields)out[f]=obj?.[f]??null;return out;}

function buildImportReport(doc,validation,assets,components,typography,responsive,{pluginId=null}={}){
  return {
    format:'SITEMIRROR_FIGMA_IMPORT_REPORT',version:2,generatedAt:new Date().toISOString(),projectId:doc.projectId,captureRevision:doc.captureRevision,
    preflight:{ screens:doc.screens.length,nodes:validation.nodeCount,assets:Object.keys(doc.assets).length,assetBytes:assets.totalBytes,variables:doc.tokens.summary,componentCandidates:components.groups.length,observedVariantGroups:components.variants.length,typographyStyles:typography.styles.length,responsiveGroups:responsive.length },
    fidelity:doc.qa,
    diagnosticsSummary:{ total:doc.diagnostics.length,errors:doc.diagnostics.filter(d=>d.severity==='error').length,warnings:doc.diagnostics.filter(d=>d.severity==='warning').length },
    security:{ offlineImporter:true,thirdPartyConversion:false,assetHashes:true,protocolValidated:true,svgSanitizer:'parsed-allowlist',liveLink:'not enabled in production default',pluginRegistration:pluginId?'FIGMA_ASSIGNED_ID_INJECTED':'ONE_TIME_FIGMA_PLUGIN_ID_REQUIRED' },
    runtimeGates:{ figmaDesktopWebRuntime:'NOT_EXECUTED_IN_BUILD_ENV',figmaRenderedPngDiff:'NOT_EXECUTED_IN_BUILD_ENV',largeDocument50k:'NOT_EXECUTED_IN_BUILD_ENV' }
  };
}

function normalizeFigmaPluginId(value){
  const s=String(value||'').trim();
  if(!s || s==='REPLACE_WITH_YOUR_FIGMA_PLUGIN_ID' || s.length>200 || /[\u0000-\u001f]/.test(s)) return null;
  return s;
}

function buildFigmaImportGuide({pluginId=null}={}) {
  const ready = !!pluginId;
  return `# Import this SiteMirror design into Figma\n\n**Important:** \`design.smfig\` is a SiteMirror design bundle, not Figma's proprietary \`.fig\` file. Do not drag \`.smfig\` into the Figma file browser.\n\n${ready ? `## Ready to import\n\n1. Unzip **figma-plugin-offline.zip**.\n2. In the **Figma Desktop app**, open any Design file.\n3. Plugins → Development → Import plugin from manifest.\n4. Select the extracted **manifest.json**.\n5. Run **SiteMirror Figma Engine v5 (Offline)**.\n6. Choose **design.smfig** from this package and click **Import / Update**.\n\nThe generated plugin already contains the Figma-assigned plugin ID configured on the SiteMirror server.` : `## One-time plugin registration required\n\nFigma requires a Figma-assigned plugin ID in \`manifest.json\`; SiteMirror cannot legally invent that ID. The included **figma-plugin-offline.zip** is therefore a setup kit until you register the plugin once.\n\n1. In the **Figma Desktop app**, create/register a new Development plugin and obtain its generated plugin ID.\n2. On Hostinger set: \`FIGMA_PLUGIN_ID=<that Figma-assigned ID>\`.\n3. Restart/redeploy SiteMirror.\n4. Re-run this capture (or any capture) and download the new Figma package.\n5. The new **figma-plugin-offline.zip** will contain a valid **manifest.json** and can be imported directly from Plugins → Development → Import plugin from manifest.\n\nFor manual setup, unzip the importer kit, copy **manifest.template.json** to **manifest.json**, replace \`FIGMA_PLUGIN_ID_HERE\` with your Figma-assigned ID, then import that manifest.`}\n\n## Files\n\n- \`design.smfig\` — editable SiteMirror SMFIG v2 bundle used by the plugin\n- \`design.smfig.json\` — human-readable protocol/debug copy\n- \`figma-plugin-offline.zip\` — ready importer when \`FIGMA_PLUGIN_ID\` is configured, otherwise setup kit\n- \`figma-import-report.json\` — preflight/fidelity report\n- \`figma-reimport-base.json\` — Smart Update baseline\n\nNo conversion cloud is required; the importer uses Figma's local Plugin API.\n`;
}

async function packagePlugin(pluginDir,outFile,{pluginId=null}={}){
  const zip=new JSZip();
  // Core importer files are mandatory. A missing code/ui file must fail the Figma artifact
  // instead of producing a ZIP that looks successful but cannot run in Figma.
  for(const name of ['code.js','ui.html']) zip.file(name,await fs.readFile(path.join(pluginDir,name)));
  for(const name of ['README.md','prepare-manifest.mjs','SETUP_PLUGIN_ID.cmd']){
    try{zip.file(name,await fs.readFile(path.join(pluginDir,name)))}catch{}
  }
  let bytes;
  try { bytes=await fs.readFile(path.join(pluginDir,'manifest.template.json')); }
  catch { bytes=await fs.readFile(path.join(pluginDir,'manifest.json')); } // legacy source tree
  const manifest=JSON.parse(bytes.toString('utf8'));
  if(pluginId){
    manifest.id=pluginId;
    zip.file('manifest.json',`${JSON.stringify(manifest,null,2)}\n`);
    zip.file('PLUGIN_STATUS.txt','READY: this importer contains the Figma-assigned plugin ID and can be imported from manifest.\n');
  }else{
    manifest.id='FIGMA_PLUGIN_ID_HERE';
    zip.file('manifest.template.json',`${JSON.stringify(manifest,null,2)}\n`);
    zip.file('SETUP_REQUIRED.txt','Figma requires an ID assigned by Figma. Create/register the development plugin once, then run prepare-manifest.mjs (or SETUP_PLUGIN_ID.cmd on Windows), or set FIGMA_PLUGIN_ID on the SiteMirror server and regenerate this package.\n');
  }
  const data=await zip.generateAsync({type:'nodebuffer',compression:'DEFLATE',compressionOptions:{level:6}});
  await fs.writeFile(outFile,data);
}
