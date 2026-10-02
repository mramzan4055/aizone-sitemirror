/*
 * SiteMirror Figma Engine v5 — first-party offline adapter.
 * SMFIG v2 remains Figma-independent; this file is only the Figma adapter.
 */
figma.showUI(__html__, { width: 500, height: 590, themeColors: true });

const LIMITS = {
  maxScreens: 240,
  maxNodes: 180000,
  maxDepth: 128,
  maxAssetBytesEach: 100 * 1024 * 1024,
  maxAssetBytesTotal: 1024 * 1024 * 1024,
  maxPluginSnapshot: 70000,
};
const MANAGED_VERSION = '5.1.0';
let availableFontsPromise;
let pending = null;
let cancelled = false;

figma.ui.onmessage = async msg => {
  try {
    if (!msg || typeof msg !== 'object') return;
    if (msg.type === 'PREFLIGHT') {
      figma.ui.postMessage({ type: 'PREFLIGHT_RESULT', result: validate(msg.document) });
      return;
    }
    if (msg.type === 'CANCEL_IMPORT') {
      cancelled = true;
      pending = null;
      return;
    }
    if (msg.type === 'IMPORT_JSON') {
      cancelled = false;
      const result = validate(msg.document);
      if (!result.ok) throw new Error(result.errors.slice(0, 8).join('; '));
      const report = await importDocument(msg.document, {}, normalizeMode(msg.mode));
      figma.ui.postMessage({ type: 'IMPORT_DONE', result: report });
      return;
    }
    if (msg.type === 'IMPORT_BEGIN') {
      cancelled = false;
      const result = validate(msg.document);
      if (!result.ok) throw new Error(result.errors.slice(0, 8).join('; '));
      const table = validateAssetTable(msg.assetTable || []);
      pending = { document: msg.document, mode: normalizeMode(msg.mode), table, assets: new Map(), received: 0, total: table.reduce((n, a) => n + a.length, 0) };
      figma.ui.postMessage({ type: 'IMPORT_READY' });
      return;
    }
    if (msg.type === 'ASSET_CHUNK') {
      if (!pending) throw new Error('No active import.');
      receiveAssetChunk(msg);
      figma.ui.postMessage({ type: 'IMPORT_PROGRESS', received: pending.received, total: pending.total });
      figma.ui.postMessage({ type: 'ASSET_ACK', id: String(msg.id || ''), offset: Number(msg.offset || 0) });
      return;
    }
    if (msg.type === 'IMPORT_COMMIT') {
      if (!pending) throw new Error('No active import.');
      const state = pending; pending = null;
      const assets = finishAssets(state);
      const report = await importDocument(state.document, assets, state.mode);
      figma.ui.postMessage({ type: 'IMPORT_DONE', result: report });
      return;
    }
  } catch (error) {
    pending = null;
    figma.ui.postMessage({ type: 'ERROR', message: String(error && error.message || error) });
  }
};

function normalizeMode(mode) {
  const v = String(mode || 'SMART').toUpperCase();
  return ['SMART', 'IMPORT', 'STRICT', 'REPLACE'].includes(v) ? v : 'SMART';
}

function validate(doc) {
  const errors = [], warnings = [];
  let count = 0, maxDepth = 0, textChars = 0;
  if (!doc || typeof doc !== 'object' || Array.isArray(doc)) return { ok: false, errors: ['Document required'], warnings, nodeCount: 0 };
  if (doc.format !== 'SITEMIRROR_FIGMA' || doc.version !== 2) errors.push('Unsupported SMFIG document.');
  if (!String(doc.projectId||'').trim() || String(doc.projectId).length>240) errors.push('projectId is required.');
  if (!Number.isSafeInteger(Number(doc.captureRevision)) || Number(doc.captureRevision) < 1) errors.push('captureRevision must be a positive integer.');
  if (!Array.isArray(doc.screens) || !doc.screens.length || doc.screens.length > LIMITS.maxScreens) errors.push('Invalid screen count.');
  const ids = new Set(), screenIds=new Set();
  const kinds=new Set(['FRAME','TEXT','IMAGE','VECTOR','SHAPE','RASTER_FALLBACK','MEDIA']);
  const classes=new Set(['NATIVE_EXACT','NATIVE_WITH_TOLERANCE','APPROXIMATED_WARNED','RASTER_FALLBACK','SKIPPED_NONVISUAL','ERROR','UNKNOWN']);
  const actions=new Set(['NAVIGATE_ROUTE','OPEN_URL','SCROLL_TO','OPEN_OVERLAY','CLOSE_OVERLAY','CHANGE_OBSERVED_VARIANT']);
  const walk = (n, depth) => {
    if (!n || typeof n !== 'object' || Array.isArray(n)) { errors.push('Invalid node.'); return; }
    count++; maxDepth = Math.max(maxDepth, depth);
    if (count > LIMITS.maxNodes) { errors.push('Node limit exceeded.'); return; }
    if (depth > LIMITS.maxDepth) { errors.push('Depth limit exceeded.'); return; }
    if (!/^node_[a-f0-9]{12,64}$/i.test(String(n.captureId||'')) || ids.has(n.captureId)) errors.push(`Invalid/duplicate captureId: ${n.captureId || '?'}`); else ids.add(n.captureId);
    if(!kinds.has(n.kind))errors.push(`Unsupported node kind: ${String(n.kind)}`);
    for (const k of ['x', 'y', 'width', 'height']) if (!Number.isFinite(Number(n.geometry && n.geometry[k]))) errors.push(`Invalid geometry on ${n.captureId || '?'}`);
    if(Number(n.geometry&&n.geometry.width)<0||Number(n.geometry&&n.geometry.height)<0)errors.push(`Negative geometry on ${n.captureId||'?'}`);
    const chars=n.text&&n.text.characters;if(typeof chars==='string'){textChars+=chars.length;if(textChars>2_000_000)errors.push('Text character budget exceeded.');}
    if(n.qa&&n.qa.classification&&!classes.has(String(n.qa.classification)))errors.push(`Invalid QA classification (${n.captureId}).`);
    for (const p of n.paints || []) if (String(p&&p.fit||'').toUpperCase() === 'STRETCH' || String(p&&p.scaleMode||'').toUpperCase()==='STRETCH') errors.push(`ImagePaint STRETCH is forbidden (${n.captureId}).`);
    for(const a of n.interactions||[]){if(!actions.has(a&&a.action))errors.push(`Unsupported interaction (${n.captureId}).`);if(a&&a.action==='OPEN_URL'&&!/^(https?:|mailto:|tel:)/i.test(String(a.url||'')))errors.push(`Unsafe external URL (${n.captureId}).`)}
    if(!Array.isArray(n.children))errors.push(`Invalid children (${n.captureId}).`);else for (const c of n.children) walk(c, depth + 1);
  };
  for (const s of doc.screens || []) {
    if (!/^screen_[a-f0-9]{12,64}$/i.test(String(s&&s.captureId||'')) || screenIds.has(s&&s.captureId) || !s.root) errors.push('Screen captureId/root required.');
    else { screenIds.add(s.captureId); walk(s.root, 0); }
  }
  const assets=doc.assets||{};let total=0;if(typeof assets!=='object'||Array.isArray(assets))errors.push('Invalid asset metadata.');else for(const [id,a] of Object.entries(assets)){if(!/^asset_[a-f0-9]{12,64}$/i.test(id))errors.push(`Invalid asset id: ${id}`);const len=Number(a&&a.byteLength);if(!Number.isSafeInteger(len)||len<0||len>LIMITS.maxAssetBytesEach)errors.push(`Invalid asset length: ${id}`);else total+=len;if(a&&a.sha256&&!/^[a-f0-9]{64}$/i.test(String(a.sha256)))errors.push(`Invalid asset hash: ${id}`)}if(total>LIMITS.maxAssetBytesTotal)errors.push('Total asset byte budget exceeded.');
  if ((doc.diagnostics || []).some(x => x && x.severity === 'error')) warnings.push('Source document contains capture diagnostics marked error.');
  return { ok: errors.length === 0, errors: unique(errors).slice(0, 40), warnings: unique(warnings).slice(0, 40), nodeCount: count, maxDepth, screens: (doc.screens || []).length, assets: Object.keys(doc.assets || {}).length };
}

function validateAssetTable(table) {
  if (!Array.isArray(table) || table.length > 20_000) throw new Error('Invalid asset table.');
  const seen = new Set(); let total = 0;
  return table.map(a => {
    const id = String(a && a.id || '');
    const length = Number(a && a.length);
    const sha256 = String(a && a.sha256 || '');
    const mime = String(a && a.mime || 'application/octet-stream').toLowerCase().trim();
    if (!/^asset_[a-f0-9]{12,64}$/i.test(id) || seen.has(id)) throw new Error('Duplicate/invalid asset id.');
    if (!Number.isSafeInteger(length) || length < 0 || length > LIMITS.maxAssetBytesEach) throw new Error(`Asset ${id} exceeds byte budget.`);
    if (!/^[a-f0-9]{64}$/i.test(sha256)) throw new Error(`Asset ${id} has an invalid SHA-256.`);
    if (!safeAssetMime(mime)) throw new Error(`Asset ${id} has a disallowed MIME type.`);
    total += length; if (total > LIMITS.maxAssetBytesTotal) throw new Error('Total asset byte budget exceeded.');
    seen.add(id);
    return { id, length, mime, sha256 };
  });
}
function safeAssetMime(mime) {
  if (!mime || mime.length > 128 || /(?:html|javascript|ecmascript|x-shockwave-flash)/i.test(mime)) return false;
  return /^(?:image|font|video|audio)\//i.test(mime) || /^(?:application\/(?:octet-stream|font-woff|font-woff2)|text\/plain)$/i.test(mime);
}

function receiveAssetChunk(msg) {
  const id = String(msg.id || ''), table = pending.table.find(a => a.id === id);
  if (!table) throw new Error(`Unknown asset ${id}.`);
  const offset = Number(msg.offset), total = Number(msg.total), bytes = toUint8(msg.bytes);
  if (!Number.isSafeInteger(offset) || offset < 0 || total !== table.length || !bytes || offset + bytes.length > total) throw new Error(`Invalid asset chunk ${id}.`);
  let row = pending.assets.get(id);
  if (!row) { row = { bytes: new Uint8Array(total), marks: [], written: 0, mime: table.mime }; pending.assets.set(id, row); }
  row.bytes.set(bytes, offset); row.marks.push([offset, offset + bytes.length]); row.written += bytes.length; pending.received += bytes.length;
}

function finishAssets(state) {
  const out = {};
  for (const a of state.table) {
    const row = state.assets.get(a.id);
    if (!row || coveredBytes(row.marks) !== a.length) throw new Error(`Asset ${a.id} is incomplete.`);
    out[a.id] = row.bytes;
  }
  return out;
}
function coveredBytes(ranges) {
  if (!ranges.length) return 0;
  const r = ranges.slice().sort((a,b) => a[0]-b[0]); let total=0, start=r[0][0], end=r[0][1];
  for (let i=1;i<r.length;i++) { if (r[i][0] <= end) end=Math.max(end,r[i][1]); else { total += end-start; start=r[i][0]; end=r[i][1]; } }
  return total + end-start;
}

async function importDocument(doc, assets, mode) {
  const preflight = validate(doc); if (!preflight.ok) throw new Error(preflight.errors.slice(0, 8).join('; '));
  const report = { projectId: String(doc.projectId), revision: Number(doc.captureRevision), mode, screens: 0, created: 0, updated: 0, preservedDesignerEdits: 0, conflicts: 0, newNodes: 0, removedNodes: 0, variables: 0, textStyles: 0, components: 0, variants: 0, slots: 0, prototypeLinks: 0, motionMapped: 0, warnings: [] };
  if (typeof figma.loadAllPagesAsync === 'function') await figma.loadAllPagesAsync();
  if (cancelled) throw new Error('Import cancelled.');

  const existing = findManagedProject(String(doc.projectId));
  const replacePrevious = mode === 'REPLACE' ? existing : null;
  const activeExisting = mode === 'REPLACE' ? { sections: [], designSections: [], activeSection: null, nodes: new Map(), screens: new Map() } : existing;
  const nodeMap = new Map();
  const smMap = new Map();
  const screenMap = new Map();
  const section = mode === 'IMPORT' || !activeExisting.sections.length ? createProjectSection(doc) : (activeExisting.activeSection || activeExisting.sections[0]);
  markActiveProjectSection(activeExisting.sections, section);
  section.name = `SiteMirror — ${safeName(doc.projectId)} — r${Number(doc.captureRevision)}`;
  section.setPluginData('sitemirrorProjectId', String(doc.projectId));
  section.setPluginData('sitemirrorRevision', String(doc.captureRevision));
  section.setPluginData('sitemirrorEngineVersion', String(doc.engineVersion || MANAGED_VERSION));
  section.setPluginData('sitemirrorProjectSection','1');

  let cursorX = nextScreenX(section);
  for (const screen of doc.screens) {
    if (cancelled) throw new Error('Import cancelled.');
    indexSm(screen.root, smMap);
    let root = mode !== 'IMPORT' ? activeExisting.screens.get(String(screen.captureId)) : null;
    if (root && mode !== 'REPLACE') {
      await syncNode(root, screen.root, screen.root.geometry, assets, mode, report, nodeMap, activeExisting.nodes);
      root.name = screenName(screen);
      root.setPluginData('sitemirrorRevision', String(doc.captureRevision));
      report.updated++;
    } else {
      root = await createNode(screen.root, screen.root.geometry, assets, doc, report, nodeMap);
      root.name = screenName(screen);
      root.x = cursorX; root.y = 0; cursorX += root.width + 160;
      section.appendChild(root);
      root.setPluginData('sitemirrorScreenCaptureId', String(screen.captureId));
      root.setPluginData('sitemirrorRoute', String(screen.route || '/'));
      root.setPluginData('sitemirrorViewport', String(screen.viewport && screen.viewport.width || ''));
      report.created++;
    }
    root.setPluginData('sitemirrorProjectId', String(doc.projectId));
    root.setPluginData('sitemirrorRevision', String(doc.captureRevision));
    screenMap.set(String(screen.captureId), root);
    report.screens++;
  }

  if (mode === 'STRICT') removeMissingManagedScreens(section, new Set(doc.screens.map(s => String(s.captureId))), report);
  const variableState = await createVariables(doc, report);
  report.variables = variableState.count;
  applyVariableModesToScreens(doc, screenMap, variableState, report);
  report.textStyles = await createTypographyStyles(doc, report);
  const dsState = ensureDesignSystemSection(doc, section, activeExisting);
  const design = dsState.existingRevision
    ? summarizeExistingDesignSystem(dsState.section)
    : await createDesignSystem(doc, dsState.section, activeExisting, nodeMap, smMap, report);
  report.components = design.components; report.variants = design.variants; report.slots = design.slots; report.componentProperties = design.properties || report.componentProperties || 0;
  report.prototypeLinks = await applyPrototypeLinks(doc, nodeMap, screenMap, report);
  report.motionMapped = await applyMotionMetadata(doc, nodeMap, report);
  collect(section, n => { if (safePlugin(n,'sitemirrorManaged') === '1') { n.setPluginData('sitemirrorProjectId', String(doc.projectId)); n.setPluginData('sitemirrorRevision', String(doc.captureRevision)); } });
  section.setPluginData('sitemirrorLastReport', truncate(JSON.stringify(report), LIMITS.maxPluginSnapshot));
  if (replacePrevious) removeManagedProject(replacePrevious);
  figma.currentPage.selection = [section];
  figma.viewport.scrollAndZoomIntoView([section]);
  return report;
}

function findManagedProject(projectId) {
  const sections = [], designSections = [], nodes = new Map(), screens = new Map();
  for (const page of figma.root.children || []) {
    for (const node of page.children || []) {
      if (node.type !== 'SECTION' || safePlugin(node,'sitemirrorProjectId') !== projectId) continue;
      if (safePlugin(node,'sitemirrorProjectSection') === '1') sections.push(node);
      if (safePlugin(node,'sitemirrorDesignSystem') === '1') designSections.push(node);
    }
  }
  const activeSection = sections.find(n => safePlugin(n,'sitemirrorActiveProjectSection') === '1') || sections[sections.length - 1] || null;
  if (activeSection) collect(activeSection, n => {
    const cid = safePlugin(n, 'sitemirrorCaptureId'); if (cid) nodes.set(cid, n);
    const sid = safePlugin(n, 'sitemirrorScreenCaptureId'); if (sid) screens.set(sid, n);
  });
  return { sections, designSections, activeSection, nodes, screens };
}
function collect(node, fn) { fn(node); if ('children' in node) for (const c of node.children) collect(c, fn); }
function removeManagedProject(found) {
  for (const section of [...(found.sections || []), ...(found.designSections || [])]) {
    try { section.remove(); } catch {}
  }
}
function createProjectSection(doc) { const s=figma.createSection(); s.name=`SiteMirror — ${safeName(doc.projectId)}`; s.x=0; s.y=0; s.setPluginData('sitemirrorProjectId',String(doc.projectId)); s.setPluginData('sitemirrorProjectSection','1'); s.setPluginData('sitemirrorActiveProjectSection','1'); return s; }
function markActiveProjectSection(sections, active) { for (const s of sections || []) { try { s.setPluginData('sitemirrorActiveProjectSection', s === active ? '1' : '0'); } catch {} } try { active.setPluginData('sitemirrorActiveProjectSection','1'); } catch {} }
function nextScreenX(section) { let x=0; for(const c of section.children || []) x=Math.max(x,Number(c.x||0)+Number(c.width||0)+160); return x; }
function screenName(s) { return `${s.route || '/'} / ${s.viewport && s.viewport.width || '?'}x${s.viewport && s.viewport.height || '?'}${s.theme && s.theme !== 'default' ? ` / ${s.theme}` : ''}${s.state && s.state !== 'default' ? ` / ${s.state}` : ''}`; }
function removeMissingManagedScreens(section, expected, report) { for (const c of [...(section.children || [])]) { const id=safePlugin(c,'sitemirrorScreenCaptureId'); if(id && !expected.has(id)){ try{c.remove(); report.removedNodes++;}catch{}} } }

async function createNode(sm, parentRect, assets, doc, report, nodeMap) {
  let node;
  const rasterOnly = !!(sm.qa && sm.qa.useRasterFallback && sm.qa.rasterFallbackAssetRef && assets[sm.qa.rasterFallbackAssetRef]);
  if (sm.kind === 'TEXT' && !rasterOnly) node = await createText(sm, report);
  else if (sm.kind === 'VECTOR' && sm.media && sm.media.svg && !rasterOnly) {
    try {
      const svg = safeSvgForImport(sm.media.svg);
      if (!svg) throw new Error('SVG rejected by importer safety policy.');
      node = figma.createNodeFromSvg(svg);
    } catch {
      node = figma.createFrame();
      report.warnings.push(`SVG fallback: ${sm.captureId}`);
    }
  } else {
    node = figma.createFrame(); node.clipsContent = false;
  }
  await applyManagedFields(node, sm, parentRect, assets, report, true);
  markManaged(node, sm, doc);
  nodeMap.set(String(sm.captureId), node);
  if ('appendChild' in node && sm.kind !== 'TEXT' && !rasterOnly) {
    for (const childSm of sm.children || []) {
      const child = await createNode(childSm, sm.geometry, assets, doc, report, nodeMap);
      node.appendChild(child);
      applyChildPlacement(node, child, childSm);
    }
    applyLayoutHint(node, sm, report);
  }
  saveBaseSnapshots(node, snapshotSm(sm, parentRect), snapshotFigma(node));
  report.newNodes++;
  return node;
}

async function syncNode(node, sm, parentRect, assets, mode, report, nodeMap, existingIndex) {
  nodeMap.set(String(sm.captureId), node);
  const sourceBase = readBaseSnapshot(node,'sitemirrorBaseSource'), figmaBase = readBaseSnapshot(node,'sitemirrorBaseFigma');
  const current = snapshotFigma(node), incoming = snapshotSm(sm, parentRect);
  const sourceChanged = sourceBase ? !same(incoming, sourceBase) : true;
  const designerChanged = figmaBase ? !same(current, figmaBase) : false;
  if (mode === 'STRICT' || !figmaBase || !sourceBase || !designerChanged) {
    await applyManagedFields(node, sm, parentRect, assets, report, false);
    saveBaseSnapshots(node, incoming, snapshotFigma(node));
  } else if (!sourceChanged) {
    report.preservedDesignerEdits++;
  } else {
    const groups = diffGroups(sourceBase, figmaBase, current, incoming);
    if (groups.apply.length) await applyManagedGroups(node, sm, parentRect, assets, groups.apply, report);
    report.conflicts += groups.conflict.length;
    report.preservedDesignerEdits += groups.preserve.length + groups.conflict.length;
    node.setPluginData('sitemirrorConflictGroups', truncate(JSON.stringify(groups.conflict), 2000));
    const after = snapshotFigma(node);
    saveBaseSnapshots(node, mergeApplied(sourceBase, incoming, groups.apply), mergeApplied(figmaBase, after, groups.apply));
  }
  markManaged(node, sm, { projectId: safePlugin(node,'sitemirrorProjectId'), captureRevision: safePlugin(node,'sitemirrorRevision') });
  if (!('children' in node) || (sm.qa && sm.qa.useRasterFallback)) return;
  const existing = new Map(); for (const c of node.children) { const id=safePlugin(c,'sitemirrorCaptureId'); if(id) existing.set(id,c); }
  const expected = new Set();
  for (const childSm of sm.children || []) {
    const cid=String(childSm.captureId); expected.add(cid);
    let child = existing.get(cid);
    if (!child && existingIndex) {
      const moved = existingIndex.get(cid);
      if (moved && moved !== node && moved.parent !== node && safePlugin(moved,'sitemirrorProjectId') === safePlugin(node,'sitemirrorProjectId')) {
        try { node.appendChild(moved); child=moved; report.updated++; } catch {}
      }
    }
    if (child) await syncNode(child, childSm, sm.geometry, assets, mode, report, nodeMap, existingIndex);
    else { child=await createNode(childSm,sm.geometry,assets,{projectId:safePlugin(node,'sitemirrorProjectId'),captureRevision:safePlugin(node,'sitemirrorRevision')},report,nodeMap); node.appendChild(child); report.updated++; }
    applyChildPlacement(node, child, childSm);
  }
  for (const [id,c] of existing) {
    if(expected.has(id) || c.parent !== node) continue;
    if (mode === 'STRICT') { try{c.remove();report.removedNodes++;}catch{} continue; }
    if (mode === 'SMART') {
      const base=readBaseSnapshot(c,'sitemirrorBaseFigma'), now=snapshotFigma(c);
      if (base && same(base,now)) { try{c.remove();report.removedNodes++;}catch{} }
      else {
        report.conflicts++; report.preservedDesignerEdits++;
        try{c.setPluginData('sitemirrorDeletedInSource',String(safePlugin(node,'sitemirrorRevision')||''));c.setPluginData('sitemirrorConflictGroups','["deleted-in-source"]')}catch{}
      }
    }
  }
  applyLayoutHint(node, sm, report);
}

async function applyManagedFields(node, sm, parentRect, assets, report, creating) {
  node.name = safeName(sm.name || sm.kind || 'Layer');
  resizeSafe(node, sm.geometry && sm.geometry.width, sm.geometry && sm.geometry.height);
  if (!isAutoPositioned(node)) { node.x = rel(sm.geometry && sm.geometry.x, parentRect && parentRect.x); node.y = rel(sm.geometry && sm.geometry.y, parentRect && parentRect.y); }
  if ('opacity' in node && Number.isFinite(Number(sm.transform && sm.transform.opacity))) node.opacity = clamp(sm.transform.opacity,0,1);
  if ('clipsContent' in node && sm.clip && sm.clip.clipsContent != null) node.clipsContent=!!sm.clip.clipsContent;
  if ('fills' in node && node.type !== 'TEXT') {
    if (sm.qa && sm.qa.useRasterFallback && sm.qa.rasterFallbackAssetRef) applyRasterFallback(node, sm.qa.rasterFallbackAssetRef, assets, report);
    else {
      applyPaints(node, sm.paints || [], assets, report);
      if ((!sm.paints || !sm.paints.length) && sm.media && (sm.media.posterAssetRef || sm.media.fallbackAssetRef)) applyMediaFallback(node, sm.media, assets, report);
    }
  }
  applyEffects(node, sm.effects || [], report); applyRadii(node, sm.borders || {}); applyStrokes(node, sm.borders || {});
  if (node.type === 'TEXT') await applyText(node, sm, report, creating);
}
async function applyManagedGroups(node, sm, parentRect, assets, groups, report) {
  const set=new Set(groups);
  if(set.has('geometry')) { resizeSafe(node,sm.geometry&&sm.geometry.width,sm.geometry&&sm.geometry.height); if(!isAutoPositioned(node)){node.x=rel(sm.geometry&&sm.geometry.x,parentRect&&parentRect.x);node.y=rel(sm.geometry&&sm.geometry.y,parentRect&&parentRect.y);} }
  if(set.has('fills') && 'fills' in node && node.type!=='TEXT') { if(sm.qa&&sm.qa.useRasterFallback&&sm.qa.rasterFallbackAssetRef)applyRasterFallback(node,sm.qa.rasterFallbackAssetRef,assets,report);else applyPaints(node,sm.paints||[],assets,report); }
  if(set.has('effects')) applyEffects(node,sm.effects||[],report);
  if(set.has('borders')) { applyRadii(node,sm.borders||{});applyStrokes(node,sm.borders||{}); }
  if(set.has('opacity') && 'opacity' in node)node.opacity=clamp((sm.transform&&sm.transform.opacity)??1,0,1);
  if(set.has('text') && node.type==='TEXT') await applyText(node,sm,report,false);
  if(set.has('layout') && 'appendChild' in node) applyLayoutHint(node,sm,report);
  if(set.has('name')) node.name=safeName(sm.name||sm.kind||'Layer');
}
function markManaged(node, sm, doc) { node.setPluginData('sitemirrorCaptureId',String(sm.captureId||''));node.setPluginData('sitemirrorContentHash',String(sm.contentHash||sm.qa&&sm.qa.contentHash||''));node.setPluginData('sitemirrorManaged','1');if(doc&&doc.projectId)node.setPluginData('sitemirrorProjectId',String(doc.projectId));if(doc&&doc.captureRevision)node.setPluginData('sitemirrorRevision',String(doc.captureRevision));node.setPluginData('sitemirrorEngineVersion',MANAGED_VERSION); }

function sourceTextSnapshot(sm){const t=sm&&sm.text||null;if(!t)return null;return{characters:String(t.characters||''),base:t.base||null,runs:t.runs||[],autoResize:t.autoResize||null,maxLines:t.maxLines??null,truncation:t.truncation||null,paragraphIndent:t.paragraphIndent||0,list:t.list||null}}
function figmaTextSnapshot(n){if(n.type!=='TEXT')return null;return{characters:String(n.characters||''),fontName:stable(n.fontName),fontSize:stable(n.fontSize),lineHeight:stable(n.lineHeight),letterSpacing:stable(n.letterSpacing),fills:stable(n.fills),align:n.textAlignHorizontal,textCase:stable(n.textCase),decoration:stable(n.textDecoration),autoResize:n.textAutoResize,maxLines:n.maxLines??null,truncation:n.textTruncation,paragraphIndent:stable(n.paragraphIndent),wrap:stable(n.textWrapStyle)}}
function sourceBorderSnapshot(sm){return stable(sm&&sm.borders||{})}
function figmaBorderSnapshot(n){return stable({strokes:'strokes'in n?n.strokes:null,strokeWeight:'strokeWeight'in n?n.strokeWeight:null,top:'strokeTopWeight'in n?n.strokeTopWeight:null,right:'strokeRightWeight'in n?n.strokeRightWeight:null,bottom:'strokeBottomWeight'in n?n.strokeBottomWeight:null,left:'strokeLeftWeight'in n?n.strokeLeftWeight:null,topLeftRadius:n.topLeftRadius,bottomLeftRadius:n.bottomLeftRadius,topRightRadius:n.topRightRadius,bottomRightRadius:n.bottomRightRadius})}
function snapshotSm(sm,parentRect){return{geometry:{x:rel(sm.geometry&&sm.geometry.x,parentRect&&parentRect.x),y:rel(sm.geometry&&sm.geometry.y,parentRect&&parentRect.y),width:num(sm.geometry&&sm.geometry.width),height:num(sm.geometry&&sm.geometry.height)},text:sm.kind==='TEXT'?sourceTextSnapshot(sm):null,fills:stable(sm.paints||[]),borders:sourceBorderSnapshot(sm),effects:stable(sm.effects||[]),opacity:num(sm.transform&&sm.transform.opacity,1),layout:stable(sm.layout&&sm.layout.figmaHint||null),name:safeName(sm.name||sm.kind||'Layer')}}
function snapshotFigma(n){return{geometry:{x:num(n.x),y:num(n.y),width:num(n.width),height:num(n.height)},text:figmaTextSnapshot(n),fills:'fills'in n?stable(n.fills):null,borders:figmaBorderSnapshot(n),effects:'effects'in n?stable(n.effects):null,opacity:'opacity'in n?num(n.opacity,1):1,layout:'layoutMode'in n?{type:n.layoutMode,direction:n.layoutMode,gap:n.itemSpacing,rowGap:n.counterAxisSpacing,wrap:'layoutWrap'in n?n.layoutWrap:null}:null,name:safeName(n.name)}}
function saveBaseSnapshots(n,source,figmaSnap){try{n.setPluginData('sitemirrorBaseSource',truncate(JSON.stringify(source),LIMITS.maxPluginSnapshot));n.setPluginData('sitemirrorBaseFigma',truncate(JSON.stringify(figmaSnap),LIMITS.maxPluginSnapshot));}catch{}}
function readBaseSnapshot(n,key){try{const s=n.getPluginData(key);return s?JSON.parse(s):null;}catch{return null}}
const MERGE_FIELDS=['geometry','text','fills','borders','effects','opacity','layout','name'];
function diffGroups(sourceBase,figmaBase,current,incoming){const apply=[],preserve=[],conflict=[];for(const k of MERGE_FIELDS){const c=!same(current&&current[k],figmaBase&&figmaBase[k]),src=!same(incoming&&incoming[k],sourceBase&&sourceBase[k]);if(src&&!c)apply.push(k);else if(!src&&c)preserve.push(k);else if(src&&c)conflict.push(k);}return{apply,preserve,conflict}}
function mergeApplied(base,next,fields){const out=JSON.parse(JSON.stringify(base||{}));for(const k of fields)out[k]=next[k];for(const k of MERGE_FIELDS)if(!(k in out))out[k]=next[k];return out}

function applyLayoutHint(frame, sm, report) {
  if (!('layoutMode' in frame)) return;
  const h=sm.layout&&sm.layout.figmaHint;if(!h||!['AUTO','GRID'].includes(h.type))return;
  try{
    if(h.type==='GRID'){
      frame.layoutMode='GRID';
      if(Array.isArray(h.columns)&&'gridColumnSizes'in frame)frame.gridColumnSizes=h.columns.map(gridTrack);
      if(Array.isArray(h.rows)&&'gridRowSizes'in frame)frame.gridRowSizes=h.rows.map(gridTrack);
      if(Number.isFinite(Number(h.columnGap)))frame.gridColumnGap=Math.max(0,Number(h.columnGap));
      if(Number.isFinite(Number(h.rowGap)))frame.gridRowGap=Math.max(0,Number(h.rowGap));
      if('gridItemsPositioning'in frame&&h.autoFlow)frame.gridItemsPositioning=String(h.autoFlow).toLowerCase().startsWith('column')?'COLUMN_AUTO_FLOW':'ROW_AUTO_FLOW';
      if('gridAutoTracks'in frame&&h.autoFlow)frame.gridAutoTracks=String(h.autoFlow).toLowerCase().startsWith('column')?'COLUMNS':'ROWS';
    }else{
      frame.layoutMode=h.direction==='vertical'?'VERTICAL':'HORIZONTAL';
      if(h.wrap&&'layoutWrap'in frame)frame.layoutWrap='WRAP';
      if(Number.isFinite(Number(h.gap)))frame.itemSpacing=Number(h.gap);
      if(h.wrap&&Number.isFinite(Number(h.rowGap))&&'counterAxisSpacing'in frame)frame.counterAxisSpacing=Math.max(0,Number(h.rowGap));
      if(['MIN','MAX','CENTER','SPACE_BETWEEN'].includes(h.primaryAlign))frame.primaryAxisAlignItems=h.primaryAlign;
      if(['MIN','MAX','CENTER','BASELINE'].includes(h.counterAlign))frame.counterAxisAlignItems=h.counterAlign;
      const p=h.padding||{};frame.paddingTop=Math.max(0,num(p.top));frame.paddingRight=Math.max(0,num(p.right));frame.paddingBottom=Math.max(0,num(p.bottom));frame.paddingLeft=Math.max(0,num(p.left));
    }
    for(const [field,value] of [['minWidth',sm.sizing&&sm.sizing.minWidth],['maxWidth',sm.sizing&&sm.sizing.maxWidth],['minHeight',sm.sizing&&sm.sizing.minHeight],['maxHeight',sm.sizing&&sm.sizing.maxHeight]])if(field in frame&&value!=null&&Number.isFinite(Number(value)))frame[field]=Math.max(0,Number(value));
  }catch(e){report.warnings.push(`Layout rollback ${sm.captureId}: ${shortErr(e)}`);try{frame.layoutMode='NONE'}catch{}}
}
function applyChildPlacement(parent,child,sm){try{if(parent.layoutMode==='GRID'&&typeof child.setGridChildPosition==='function'){const w=sm.layout&&sm.layout.web||{};const row=gridIndex(w.gridRowStart),col=gridIndex(w.gridColumnStart);if(row!=null&&col!=null)child.setGridChildPosition(row,col);const rs=gridSpan(w.gridRowStart,w.gridRowEnd),cs=gridSpan(w.gridColumnStart,w.gridColumnEnd);if(rs&&'gridRowSpan'in child)child.gridRowSpan=rs;if(cs&&'gridColumnSpan'in child)child.gridColumnSpan=cs;if('gridChildHorizontalAlign'in child)child.gridChildHorizontalAlign=gridAlign(w.justifySelf);if('gridChildVerticalAlign'in child)child.gridChildVerticalAlign=gridAlign(w.alignSelf);}else if(parent.layoutMode&&parent.layoutMode!=='NONE'&&sm.layout&&sm.layout.web&&['absolute','fixed','sticky'].includes(sm.layout.web.position)&&'layoutPositioning'in child)child.layoutPositioning='ABSOLUTE';if(parent.layoutMode&&parent.layoutMode!=='NONE'&&(!('layoutPositioning'in child)||child.layoutPositioning!=='ABSOLUTE')){const sh=String(sm.sizing&&sm.sizing.horizontal||'FIXED'),sv=String(sm.sizing&&sm.sizing.vertical||'FIXED');if('layoutSizingHorizontal'in child&&['FIXED','HUG','FILL'].includes(sh))child.layoutSizingHorizontal=sh;if('layoutSizingVertical'in child&&['FIXED','HUG','FILL'].includes(sv))child.layoutSizingVertical=sv;}}catch{}}
function gridIndex(v){const m=String(v||'').match(/^(-?\d+)$/);return m?Math.max(0,Number(m[1])-1):null}function gridSpan(a,b){const x=gridIndex(a),y=gridIndex(b);return x!=null&&y!=null&&y>x?y-x:null}function gridAlign(v){return({'start':'MIN','flex-start':'MIN','center':'CENTER','end':'MAX','flex-end':'MAX'}[String(v||'').toLowerCase()]||'AUTO')}
function gridTrack(t){const type=String(t&&t.type||'').toUpperCase();if(type==='FIXED')return{type:'FIXED',value:Math.max(0,num(t.value))};if(type==='FLEX')return{type:'FLEX',value:Math.max(.0001,num(t.value,1))};return{type:'HUG'}}

async function createText(sm,report){const t=figma.createText();await applyText(t,sm,report,true);return t}
async function applyText(t,sm,report,creating){const text=sm.text||{},base=text.base||{};try{const resolved=await resolveFont(base.font||base,report,sm.captureId);const font=resolved.font;await figma.loadFontAsync(font);t.fontName=font;if(creating||t.characters!==String(text.characters||''))t.characters=String(text.characters||'');if(Number.isFinite(Number(base.fontSize)))t.fontSize=Math.max(1,Number(base.fontSize));if(base.color){const p=solidPaint(base.color);if(p)t.fills=[p]}if(['LEFT','CENTER','RIGHT','JUSTIFIED'].includes(base.align))t.textAlignHorizontal=base.align;if(text.autoResize&&['NONE','WIDTH_AND_HEIGHT','HEIGHT'].includes(text.autoResize))t.textAutoResize=text.autoResize;if(Number.isFinite(Number(base.lineHeight)))t.lineHeight={unit:'PIXELS',value:Math.max(0,Number(base.lineHeight))};if(Number.isFinite(Number(base.letterSpacing)))t.letterSpacing={unit:'PIXELS',value:Number(base.letterSpacing)};const tc=textCase(base.textTransform);if(tc&&'textCase'in t)t.textCase=tc;const td=textDecoration(base.decoration);if(td&&'textDecoration'in t)t.textDecoration=td;if(Number.isFinite(Number(text.paragraphIndent))&&'paragraphIndent'in t)t.paragraphIndent=Math.max(0,Number(text.paragraphIndent));const wrap=textWrapStyle(base.textWrap);if(wrap&&'textWrapStyle'in t)t.textWrapStyle=wrap;if('textTruncation'in t)t.textTruncation=text.truncation==='ENDING'?'ENDING':'DISABLED';if('maxLines'in t)t.maxLines=text.maxLines&&Number(text.maxLines)>=1?Math.floor(Number(text.maxLines)):null;if(text.list&&t.characters.length&&typeof t.setRangeListOptions==='function'){const listType=listTypeFor(text.list.type);if(listType)try{t.setRangeListOptions(0,t.characters.length,{type:listType})}catch{}}
for(const run of text.runs||[]){const start=Math.max(0,Math.min(t.characters.length,num(run.start))),end=Math.max(start,Math.min(t.characters.length,num(run.end)));if(end<=start)continue;const st=run.style||{};try{if(st.font){const rr=await resolveFont(st.font,report,`${sm.captureId}:${start}-${end}`);await figma.loadFontAsync(rr.font);t.setRangeFontName(start,end,rr.font)}if(Number.isFinite(Number(st.fontSize)))t.setRangeFontSize(start,end,Math.max(1,Number(st.fontSize)));if(st.color){const p=solidPaint(st.color);if(p)t.setRangeFills(start,end,[p])}if(Number.isFinite(Number(st.lineHeight))&&typeof t.setRangeLineHeight==='function')t.setRangeLineHeight(start,end,{unit:'PIXELS',value:Math.max(0,Number(st.lineHeight))});if(Number.isFinite(Number(st.letterSpacing))&&typeof t.setRangeLetterSpacing==='function')t.setRangeLetterSpacing(start,end,{unit:'PIXELS',value:Number(st.letterSpacing)});const rtc=textCase(st.textTransform);if(rtc&&typeof t.setRangeTextCase==='function')t.setRangeTextCase(start,end,rtc);const rtd=textDecoration(st.decoration);if(rtd&&typeof t.setRangeTextDecoration==='function')t.setRangeTextDecoration(start,end,rtd);const rw=textWrapStyle(st.textWrap);if(rw&&typeof t.setRangeTextWrapStyle==='function')t.setRangeTextWrapStyle(start,end,rw);if(run.hyperlink&&run.hyperlink.url&&/^(https?:|mailto:|tel:)/i.test(String(run.hyperlink.url)))t.setRangeHyperlink(start,end,{type:'URL',value:String(run.hyperlink.url)});}catch(e){report.warnings.push(`Text run ${sm.captureId}: ${shortErr(e)}`)}}}catch(e){report.warnings.push(`Font/text fallback ${sm.captureId}: ${shortErr(e)}`);try{const fallback={family:'Inter',style:'Regular'};await figma.loadFontAsync(fallback);t.fontName=fallback;t.characters=String(text.characters||'')}catch{}}}
function textCase(v){return({'uppercase':'UPPER','lowercase':'LOWER','capitalize':'TITLE'}[String(v||'').toLowerCase()]||null)}
function textDecoration(v){const s=String(v||'').toLowerCase();if(s.includes('underline'))return'UNDERLINE';if(s.includes('line-through'))return'STRIKETHROUGH';return s==='none'?'NONE':null}
function textWrapStyle(v){const s=String(v||'').toLowerCase();if(s.includes('balance'))return'BALANCE';if(s.includes('pretty'))return'PRETTY';if(s)return'AUTO';return null}
function listTypeFor(v){const s=String(v||'').toLowerCase();if(!s||s==='none')return null;if(/decimal|roman|alpha|counter/.test(s))return'ORDERED';return'UNORDERED'}

async function resolveFont(f,report,context){const family=String(f&& (f.family||f.fontFamily)||'Inter').split(',')[0].trim().replace(/^['"]|['"]$/g,'')||'Inter';const style=String(f&& (f.style||f.fontStyle)||'Regular');if(!availableFontsPromise)availableFontsPromise=figma.listAvailableFontsAsync();const fonts=await availableFontsPromise;const exact=fonts.find(x=>x.fontName.family.toLowerCase()===family.toLowerCase()&&x.fontName.style.toLowerCase()===style.toLowerCase());const familyMatch=fonts.find(x=>x.fontName.family.toLowerCase()===family.toLowerCase());const any=exact||familyMatch||fonts.find(x=>x.fontName.family==='Inter');const base=any&&any.fontName||{family:'Inter',style:'Regular'};const substituted=!exact;if(substituted&&report){report.fontSubstitutions=(report.fontSubstitutions||0)+1;if((report.fontSubstitutionDetails||[]).length<80){report.fontSubstitutionDetails=report.fontSubstitutionDetails||[];report.fontSubstitutionDetails.push({context:String(context||''),requested:{family,style},used:base})}}const vars=parseVariationSettings(f&&f.variationSettings);return{font:vars?{...base,variationSettings:vars}:base,substituted}}

function parseVariationSettings(v){const out={};for(const m of String(v||'').matchAll(/["']([A-Za-z0-9]{4})["']\s+(-?[\d.]+)/g))out[m[1]]=Number(m[2]);return Object.keys(out).length?out:undefined}

function applyRasterFallback(node,assetRef,assets,report){const bytes=assets[assetRef];if(!bytes)return;try{const image=figma.createImage(bytes);node.fills=[{type:'IMAGE',imageHash:image.hash,scaleMode:'FILL',opacity:1}];node.setPluginData('sitemirrorRasterFallback','1')}catch(e){report.warnings.push(`Raster fallback: ${shortErr(e)}`)}}
function applyMediaFallback(node,media,assets,report){const id=media.posterAssetRef||media.fallbackAssetRef,bytes=assets[id];if(!bytes)return;try{const image=figma.createImage(bytes);node.fills=[{type:'IMAGE',imageHash:image.hash,scaleMode:imageScaleMode(media.fit),opacity:1}];node.setPluginData('sitemirrorMediaType',String(media.type||''));if(media.url)node.setPluginData('sitemirrorMediaUrl',truncate(String(media.url),4000));}catch(e){report.warnings.push(`Media fallback: ${shortErr(e)}`)}}
function applyPaints(node,paints,assets,report){if(!('fills'in node))return;const out=[];for(const p of paints){if(p.type==='SOLID'){const sp=solidPaint(p.color,p.opacity);if(sp)out.push(sp)}else if(p.type==='IMAGE'){const bytes=assets[p.assetRef];if(!bytes){if(p.assetRef)report.warnings.push(`Missing bundled image ${p.assetRef}`);continue}try{const image=figma.createImage(bytes);out.push({type:'IMAGE',imageHash:image.hash,scaleMode:imageScaleMode(p.fit),opacity:clamp(p.opacity==null?1:p.opacity,0,1)})}catch(e){report.warnings.push(`Image paint: ${shortErr(e)}`)}}else if(['LINEAR_GRADIENT','RADIAL_GRADIENT','ANGULAR_GRADIENT','DIAMOND_GRADIENT'].includes(p.type)){const gp=gradientPaint(p);if(gp)out.push(gp)}}try{node.fills=out}catch(e){report.warnings.push(`Paint fallback: ${shortErr(e)}`)}}
function gradientPaint(p){const map={LINEAR_GRADIENT:'GRADIENT_LINEAR',RADIAL_GRADIENT:'GRADIENT_RADIAL',ANGULAR_GRADIENT:'GRADIENT_ANGULAR',DIAMOND_GRADIENT:'GRADIENT_DIAMOND'};const stops=(p.stops||[]).map(s=>{const c=color(s.color);return c?{position:clamp(s.position,0,1),color:c}:null}).filter(Boolean);if(stops.length<2)return null;return{type:map[p.type],gradientStops:stops,gradientTransform:p.transform||[[1,0,0],[0,1,0]],opacity:clamp(p.opacity==null?1:p.opacity,0,1)}}
function applyEffects(node,effects,report){if(!('effects'in node))return;const out=[];for(const e of effects){if(!e)continue;if((e.type==='DROP_SHADOW'||e.type==='INNER_SHADOW')&&Number.isFinite(Number(e.blur))){const c=color(e.color||'rgba(0,0,0,.25)')||{r:0,g:0,b:0,a:.25};out.push({type:e.type,visible:true,blendMode:'NORMAL',color:c,offset:{x:num(e.x),y:num(e.y)},radius:Math.max(0,num(e.blur)),spread:Math.max(0,num(e.spread))})}else if((e.type==='LAYER_BLUR'||e.type==='BACKGROUND_BLUR')&&Number.isFinite(Number(e.radius))){out.push({type:e.type,visible:true,radius:Math.max(0,num(e.radius))})}}try{node.effects=out}catch(e){if(out.length)report.warnings.push(`Effect fallback: ${shortErr(e)}`)}}

function applyRadii(node,b){if(!('topLeftRadius'in node))return;const r=b.radius||{};try{node.topLeftRadius=Math.max(0,num(r.topLeft));node.topRightRadius=Math.max(0,num(r.topRight));node.bottomRightRadius=Math.max(0,num(r.bottomRight));node.bottomLeftRadius=Math.max(0,num(r.bottomLeft))}catch{}}
function applyStrokes(node,b){if(!('strokes'in node))return;const w=b.widths||{},c=b.colors||{};const first=color(c.top||c.right||c.bottom||c.left);if(!first||Math.max(num(w.top),num(w.right),num(w.bottom),num(w.left))<=0)return;try{node.strokes=[{type:'SOLID',color:{r:first.r,g:first.g,b:first.b},opacity:first.a}];const same=Math.abs(num(w.top)-num(w.right))<.001&&Math.abs(num(w.top)-num(w.bottom))<.001&&Math.abs(num(w.top)-num(w.left))<.001;if(same)node.strokeWeight=Math.max(0,num(w.top));else{if('strokeTopWeight'in node)node.strokeTopWeight=Math.max(0,num(w.top));if('strokeRightWeight'in node)node.strokeRightWeight=Math.max(0,num(w.right));if('strokeBottomWeight'in node)node.strokeBottomWeight=Math.max(0,num(w.bottom));if('strokeLeftWeight'in node)node.strokeLeftWeight=Math.max(0,num(w.left));}}catch{}}

function imageScaleMode(fit){const v=String(fit||'cover').toLowerCase();if(v==='contain'||v==='scale-down')return'FIT';if(v==='tile')return'TILE';return'FILL'}

async function createVariables(doc,report){if(!figma.variables||typeof figma.variables.createVariableCollection!=='function')return{count:0,collection:null,modeByName:new Map(),varsByName:new Map()};const authored=doc.tokens&&doc.tokens.authored||{};if(!Object.keys(authored).length)return{count:0,collection:null,modeByName:new Map(),varsByName:new Map()};let collection;try{const locals=typeof figma.variables.getLocalVariableCollectionsAsync==='function'?await figma.variables.getLocalVariableCollectionsAsync():[];collection=locals.find(c=>c.name===`SiteMirror / ${doc.projectId}`)||figma.variables.createVariableCollection(`SiteMirror / ${doc.projectId}`);const wantedModes=[...new Set((doc.tokens&&doc.tokens.modes||['default']).map(x=>String(x||'default')).filter(Boolean))].slice(0,64);if(!wantedModes.length)wantedModes.push('default');try{if(collection.modes&&collection.modes[0]&&collection.modes[0].name!==wantedModes[0])collection.renameMode(collection.modes[0].modeId,wantedModes[0])}catch(e){report.warnings.push(`Variable mode rename: ${shortErr(e)}`)}const modeByName=new Map((collection.modes||[]).map(m=>[m.name,m.modeId]));for(const name of wantedModes){if(modeByName.has(name))continue;try{const id=collection.addMode(name);modeByName.set(name,id)}catch(e){report.warnings.push(`Variable mode ${name}: ${shortErr(e)}`)}}let count=0;const localVars=typeof figma.variables.getLocalVariablesAsync==='function'?await figma.variables.getLocalVariablesAsync():[];const varsByName=new Map();for(const row of Object.values(authored)){if(!row||!row.name)continue;const type=['COLOR','FLOAT','BOOLEAN','STRING'].includes(row.type)?row.type:'STRING';let v=localVars.find(x=>x.variableCollectionId===collection.id&&x.name===row.name);try{if(!v)v=figma.variables.createVariable(row.name,collection,type);v.setPluginData('sitemirrorProjectId',String(doc.projectId));varsByName.set(row.name,v);count++}catch(e){report.warnings.push(`Variable ${row.name}: ${shortErr(e)}`)}}for(const row of Object.values(authored)){const v=varsByName.get(row&&row.name);if(!v)continue;for(const [modeName,modeId] of modeByName){let raw=row.values&&Object.prototype.hasOwnProperty.call(row.values,modeName)?row.values[modeName]:row.raw;try{const aliasName=exactVariableAlias(raw);const target=aliasName?varsByName.get(aliasName):null;const value=target&&target.resolvedType===v.resolvedType&&typeof figma.variables.createVariableAlias==='function'?figma.variables.createVariableAlias(target):variableValue(v.resolvedType,raw);if(value!=null)v.setValueForMode(modeId,value)}catch(e){report.warnings.push(`Variable ${row.name}/${modeName}: ${shortErr(e)}`)}}}return{count,collection,modeByName,varsByName}}catch(e){report.warnings.push(`Variables: ${shortErr(e)}`);return{count:0,collection:null,modeByName:new Map(),varsByName:new Map()}}}
function exactVariableAlias(raw){const m=String(raw||'').trim().match(/^var\(\s*(--[A-Za-z0-9_-]+)\s*\)$/);return m?m[1]:null}
function applyVariableModesToScreens(doc,screenMap,state,report){if(!state||!state.collection||!state.modeByName)return;for(const s of doc.screens||[]){const node=screenMap.get(String(s.captureId));const modeId=state.modeByName.get(String(s.theme||'default'))||state.modeByName.get('default');if(!node||!modeId||typeof node.setExplicitVariableModeForCollection!=='function')continue;try{node.setExplicitVariableModeForCollection(state.collection,modeId)}catch(e){report.warnings.push(`Screen variable mode ${s.captureId}: ${shortErr(e)}`)}}}

function variableValue(type,raw){if(type==='COLOR')return color(raw);if(type==='FLOAT'){const m=String(raw||'').match(/-?[\d.]+/);return m?Number(m[0]):null}if(type==='BOOLEAN')return String(raw).trim().toLowerCase()==='true';return String(raw==null?'':raw)}
async function createTypographyStyles(doc,report){if(typeof figma.createTextStyle!=='function')return 0;const styles=doc.designSystem&&doc.designSystem.typography&&doc.designSystem.typography.styles||[];let count=0;const existing=typeof figma.getLocalTextStylesAsync==='function'?await figma.getLocalTextStylesAsync():[];for(const row of styles.slice(0,250)){try{const name=`SiteMirror/${safeName(doc.projectId)}/${row.id.slice(-8)}`;let st=existing.find(x=>x.name===name)||figma.createTextStyle();st.name=name;const s=row.style||{},resolved=await resolveFont(s.font||s,report,`text-style:${row.id}`),font=resolved.font;await figma.loadFontAsync(font);st.fontName=font;if(Number.isFinite(Number(s.fontSize)))st.fontSize=Math.max(1,Number(s.fontSize));if(Number.isFinite(Number(s.lineHeight)))st.lineHeight={unit:'PIXELS',value:Number(s.lineHeight)};if(Number.isFinite(Number(s.letterSpacing)))st.letterSpacing={unit:'PIXELS',value:Number(s.letterSpacing)};count++}catch(e){report.warnings.push(`Text style: ${shortErr(e)}`)}}return count}

function ensureDesignSystemSection(doc,projectSection,existing){
  const revision=String(Number(doc.captureRevision)||1);
  const name=`SiteMirror Design System — ${safeName(doc.projectId)} — r${revision}`;
  let found=(existing&&existing.designSections||[]).find(n=>safePlugin(n,'sitemirrorRevision')===revision)||null;
  if(!found){
    for(const n of figma.currentPage.children){
      if(n.type==='SECTION'&&n.name===name){found=n;break;}
    }
  }
  const existingRevision=!!found;
  if(!found){
    found=figma.createSection();
    found.name=name;
    found.x=projectSection.x;
    found.y=projectSection.y+projectSection.height+240+Math.max(0,(Number(doc.captureRevision)||1)-1)*120;
  }
  found.setPluginData('sitemirrorProjectId',String(doc.projectId));
  found.setPluginData('sitemirrorRevision',revision);
  found.setPluginData('sitemirrorDesignSystem','1');
  return {section:found,existingRevision};
}
function summarizeExistingDesignSystem(section){
  let components=0,variants=0,slots=0,properties=0;
  collect(section,n=>{
    if(n.type==='COMPONENT'){
      components++;
      try{
        const defs=n.componentPropertyDefinitions||{};
        for(const d of Object.values(defs)){if(d&&d.type==='SLOT')slots++;else if(d)properties++;}
      }catch{}
    }
    if(n.type==='COMPONENT_SET')variants++;
  });
  return{components,variants,slots,properties};
}
async function createDesignSystem(doc,section,existing,nodeMap,smMap,report){
  let components=0,variants=0,slots=0,properties=0,x=0,y=0;
  for(const g of (doc.designSystem&&doc.designSystem.components&&doc.designSystem.components.groups||[]).slice(0,160)){
    if(cancelled)break;if(doc.settings&&doc.settings.components==='OFF')break;
    if(doc.settings&&doc.settings.components!=='AGGRESSIVE'&&g.status!=='SAFE'&&g.confidence<.86)continue;
    if(doc.settings&&doc.settings.components==='AGGRESSIVE'&&g.confidence<.72)continue;
    const source=nodeMap.get(String(g.instances&&g.instances[0]&&g.instances[0].captureId));
    if(!source||typeof source.clone!=='function'||typeof figma.createComponentFromNode!=='function')continue;
    try{
      const clone=source.clone();section.appendChild(clone);clone.x=x;clone.y=y;
      const comp=figma.createComponentFromNode(clone);comp.name=`SM/${g.id.slice(-10)}`;comp.setPluginData('sitemirrorComponentId',String(g.id));comp.setPluginData('sitemirrorProjectId',String(doc.projectId));components++;
      for(const slot of g.slots||[]){if(typeof comp.addComponentProperty!=='function')break;const child=comp.children&&comp.children[slot.index];if(!child||!('componentPropertyReferences'in child))continue;try{const prop=comp.addComponentProperty(slot.name||'Content','SLOT','',{description:'SiteMirror inferred slot',slotSettings:{displayEmptyByDefault:true}});child.componentPropertyReferences={...(child.componentPropertyReferences||{}),slotContentId:prop};slots++}catch{}}
      for(const propDef of g.properties||[]){if(typeof comp.addComponentProperty!=='function'||propDef.type!=='TEXT')continue;const child=nodeAtPath(comp,propDef.path);if(!child||child.type!=='TEXT'||!('componentPropertyReferences'in child))continue;try{const propName=comp.addComponentProperty(propDef.name||'Text','TEXT',String(propDef.defaultValue||''),{description:'SiteMirror inferred editable text property'});child.componentPropertyReferences={...(child.componentPropertyReferences||{}),characters:propName};properties++}catch(e){report.warnings.push(`Component property ${g.id}: ${shortErr(e)}`)}}
      x+=comp.width+80;if(x>3200){x=0;y+=Math.max(500,comp.height+100)}
    }catch(e){report.warnings.push(`Component ${g.id}: ${shortErr(e)}`)}
  }
  for(const g of (doc.designSystem&&doc.designSystem.components&&doc.designSystem.components.variants||[]).slice(0,120)){
    if(cancelled)break;const comps=[];
    for(const v of g.variants||[]){const source=nodeMap.get(String(v.nodeCaptureId));if(!source||typeof source.clone!=='function')continue;try{const clone=source.clone();section.appendChild(clone);const c=figma.createComponentFromNode(clone);c.name=`State=${safeName(v.state||'default')}`;comps.push(c)}catch{}}
    if(comps.length>1&&typeof figma.combineAsVariants==='function'){try{const set=figma.combineAsVariants(comps,section);set.name=`SM Variant/${stableName(g.sourcePath||g.id)}`;set.x=x;set.y=y;variants++;x+=set.width+100;if(x>3200){x=0;y+=Math.max(500,set.height+100)}}catch(e){report.warnings.push(`Variant ${g.id}: ${shortErr(e)}`)}}
  }
  report.componentProperties=properties;
  return{components,variants,slots,properties}
}
function nodeAtPath(root,path){let n=root;for(const idx of path||[]){if(!n||!('children'in n)||!n.children[idx])return null;n=n.children[idx]}return n}


async function applyPrototypeLinks(doc,nodeMap,screenMap,report){let count=0;if(doc.settings&&doc.settings.interactions==='OFF')return 0;const byRoute=new Map();for(const s of doc.screens||[])if(s.state==='default'||!byRoute.has(normalizeRoute(s.route)))byRoute.set(normalizeRoute(s.route),screenMap.get(String(s.captureId)));for(const s of doc.screens||[]){for(const sm of flattenSm(s.root)){const node=nodeMap.get(String(sm.captureId));if(!node||typeof node.setReactionsAsync!=='function')continue;const actions=[];for(const action of sm.interactions||[]){if(action.action==='NAVIGATE_ROUTE'){const target=byRoute.get(normalizeRoute(action.route));if(target)actions.push({type:'NODE',destinationId:target.id,navigation:'NAVIGATE',transition:null,preserveScrollPosition:false})}else if(action.action==='OPEN_URL'&&/^(https?:|mailto:|tel:)/i.test(String(action.url||''))){actions.push({type:'URL',url:String(action.url)})}}if(!actions.length)continue;try{await node.setReactionsAsync([{trigger:{type:'ON_CLICK'},actions}]);count+=actions.length}catch(e){report.warnings.push(`Prototype link ${sm.captureId}: ${shortErr(e)}`)}}}return count}

function walkSm(n,fn){if(!n)return;fn(n);for(const c of n.children||[])walkSm(c,fn)}
function flattenSm(root){const out=[];walkSm(root,n=>out.push(n));return out}
async function applyMotionMetadata(doc,nodeMap,report){let count=0;if(doc.settings&&doc.settings.motion==='OFF')return 0;for(const s of doc.screens||[])walkSm(s.root,sm=>{if(!sm.motion||!sm.motion.length)return;const node=nodeMap.get(String(sm.captureId));if(!node)return;try{node.setPluginData('sitemirrorMotion',truncate(JSON.stringify(sm.motion),5000));count++}catch{}});return count}

function safeSvgForImport(svg){
  const raw=String(svg||'');
  if(!raw||raw.length>5_000_000)return null;
  if(/<(?:script|foreignObject|iframe|object|embed|audio|video)\b/i.test(raw))return null;
  if(/\son[a-z][a-z0-9:_-]*\s*=/i.test(raw))return null;
  if(/(?:href|xlink:href)\s*=\s*(["'])\s*(?:javascript:|https?:|data:text\/html)/i.test(raw))return null;
  if(/url\(\s*(["'])?\s*(?:javascript:|https?:|data:text\/html)/i.test(raw))return null;
  return sanitizeSvg(raw);
}
function sanitizeSvg(svg){let s=String(svg||'');s=s.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'').replace(/<foreignObject\b[^>]*>[\s\S]*?<\/foreignObject>/gi,'').replace(/\son[a-z]+\s*=\s*(['"])[\s\S]*?\1/gi,'').replace(/(?:href|xlink:href)\s*=\s*(['"])\s*(?:javascript:|https?:|data:text\/html)[\s\S]*?\1/gi,'');return s}
function parseCssColor(input){return color(input)}
function solidPaint(input,opacity){const c=color(input);return c?{type:'SOLID',color:{r:c.r,g:c.g,b:c.b},opacity:clamp(opacity==null?c.a:opacity,0,1)}:null}
function color(input){if(input&&typeof input==='object'&&Number.isFinite(input.r))return{r:clamp(input.r,0,1),g:clamp(input.g,0,1),b:clamp(input.b,0,1),a:clamp(input.a==null?1:input.a,0,1)};const s=String(input||'').trim().toLowerCase();if(!s||s==='transparent')return null;let m=s.match(/^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:\s*[,/]\s*([\d.]+%?))?\s*\)$/);if(m){const a=m[4]==null?1:(String(m[4]).endsWith('%')?parseFloat(m[4])/100:Number(m[4]));return{r:clamp(Number(m[1])/255,0,1),g:clamp(Number(m[2])/255,0,1),b:clamp(Number(m[3])/255,0,1),a:clamp(a,0,1)}}m=s.match(/^#([0-9a-f]{3,8})$/i);if(m){let h=m[1];if(h.length===3||h.length===4)h=h.split('').map(c=>c+c).join('');if(h.length===6)h+='ff';if(h.length===8)return{r:parseInt(h.slice(0,2),16)/255,g:parseInt(h.slice(2,4),16)/255,b:parseInt(h.slice(4,6),16)/255,a:parseInt(h.slice(6,8),16)/255}}return null}
function isAutoPositioned(n){try{return n.layoutPositioning==='AUTO'}catch{return false}}
function stable(v){try{return JSON.stringify(v)}catch{return String(v)}}function same(a,b){return stable(a)===stable(b)}
function safePlugin(n,k){try{return n.getPluginData(k)||''}catch{return''}}
function indexSm(n,map){if(!n)return;map.set(String(n.captureId),n);for(const c of n.children||[])indexSm(c,map)}
function normalizeRoute(r){try{const u=new URL(String(r||'/'),'https://sitemirror.local');return u.pathname.replace(/\/$/,'')||'/'}catch{return String(r||'/').split(/[?#]/)[0].replace(/\/$/,'')||'/'}}
function toUint8(v){if(v instanceof Uint8Array)return v;if(v&&v.buffer instanceof ArrayBuffer)return new Uint8Array(v.buffer,v.byteOffset||0,v.byteLength);if(Array.isArray(v))return new Uint8Array(v);return null}
function rel(v,p){return num(v)-num(p)}function num(v,d=0){const n=Number(v);return Number.isFinite(n)?n:d}function clamp(v,min,max){return Math.max(min,Math.min(max,num(v)))}
function resizeSafe(n,w,h){try{n.resize(Math.max(.01,num(w,.01)),Math.max(.01,num(h,.01)))}catch{}}
function safeName(v){return String(v||'Layer').replace(/[\u0000-\u001f]/g,' ').slice(0,220)}function stableName(v){return safeName(String(v||'Component').replace(/[^a-z0-9_-]+/gi,'-')).slice(0,80)}
function unique(a){return[...new Set(a)]}function truncate(s,n){return String(s||'').slice(0,n)}function shortErr(e){return truncate(String(e&&e.message||e),220)}
