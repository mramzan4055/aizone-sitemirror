/*
 * SiteMirror Figma Adapter v2 starter.
 * Production implementation should be TypeScript strict + current @figma/plugin-typings.
 * This file demonstrates security/preflight, stable metadata, corrected ImagePaint modes,
 * typed paints, native Auto Layout/Grid hints, rich text ranges, and staged import shape.
 */
figma.showUI(__html__, { width: 480, height: 520, themeColors: true });

const LIMITS = { maxScreens: 200, maxNodes: 150000, maxDepth: 128, maxAssetBytes: 100 * 1024 * 1024 };
let availableFontsPromise;

figma.ui.onmessage = async msg => {
  try {
    if (msg?.type === 'PREFLIGHT') {
      const result = validate(msg.document);
      figma.ui.postMessage({ type: 'PREFLIGHT_RESULT', result });
      return;
    }
    if (msg?.type === 'IMPORT') {
      const result = validate(msg.document);
      if (!result.ok) throw new Error(result.errors.slice(0, 6).join('; '));
      const section = figma.createSection();
      section.name = `SiteMirror — ${safeName(msg.document.projectId)}`;
      section.setPluginData('sitemirrorProjectId', String(msg.document.projectId));
      section.setPluginData('sitemirrorRevision', String(msg.document.captureRevision));
      let x = 0;
      for (const screen of msg.document.screens) {
        const root = await createNode(screen.root, screen.root.geometry, msg.assets || {});
        root.name = `${screen.route} / ${screen.viewport.width}x${screen.viewport.height}${screen.theme ? ` / ${screen.theme}` : ''}`;
        root.x = x; root.y = 0; x += root.width + 160;
        section.appendChild(root);
        root.setPluginData('sitemirrorScreenCaptureId', String(screen.captureId));
      }
      figma.currentPage.selection = [section];
      figma.viewport.scrollAndZoomIntoView([section]);
      figma.ui.postMessage({ type: 'IMPORT_DONE', count: msg.document.screens.length });
      return;
    }
  } catch (error) {
    figma.ui.postMessage({ type: 'ERROR', message: String(error?.message || error) });
  }
};

function validate(doc) {
  const errors = []; let count = 0;
  if (!doc || typeof doc !== 'object') return { ok:false, errors:['Document required'] };
  if (doc.format !== 'SITEMIRROR_FIGMA' || doc.version !== 2) errors.push('Unsupported SMFIG document');
  if (!Array.isArray(doc.screens) || !doc.screens.length || doc.screens.length > LIMITS.maxScreens) errors.push('Invalid screen count');
  const ids = new Set();
  const walk = (n, d) => {
    if (!n || typeof n !== 'object') { errors.push('Invalid node'); return; }
    if (++count > LIMITS.maxNodes) { errors.push('Node limit exceeded'); return; }
    if (d > LIMITS.maxDepth) { errors.push('Depth limit exceeded'); return; }
    if (!n.captureId || ids.has(n.captureId)) errors.push(`Invalid/duplicate captureId: ${n.captureId || '?'}`); else ids.add(n.captureId);
    for (const k of ['x','y','width','height']) if (!Number.isFinite(Number(n.geometry?.[k]))) errors.push(`Invalid geometry on ${n.captureId || '?'}`);
    for (const c of n.children || []) walk(c, d + 1);
  };
  for (const s of doc.screens || []) walk(s.root, 0);
  return { ok: errors.length === 0, errors: [...new Set(errors)].slice(0, 25), nodeCount: count };
}

async function createNode(sm, parentRect, assets) {
  let node;
  if (sm.kind === 'TEXT') node = await createText(sm);
  else if (sm.kind === 'VECTOR' && sm.media?.svg) {
    node = figma.createNodeFromSvg(sanitizeSvg(sm.media.svg));
  } else {
    node = figma.createFrame();
    node.clipsContent = false;
    applyPaints(node, sm.paints || [], assets);
    applyEffects(node, sm.effects || []);
    applyRadii(node, sm.borders || {});
  }
  node.name = safeName(sm.name || sm.kind || 'Layer');
  resizeSafe(node, sm.geometry?.width, sm.geometry?.height);
  node.x = Number(sm.geometry?.x || 0) - Number(parentRect?.x || 0);
  node.y = Number(sm.geometry?.y || 0) - Number(parentRect?.y || 0);
  node.setPluginData('sitemirrorCaptureId', String(sm.captureId || ''));
  node.setPluginData('sitemirrorContentHash', String(sm.qa?.contentHash || sm.contentHash || ''));
  node.setPluginData('sitemirrorManaged', '1');

  if ('opacity' in node && Number.isFinite(Number(sm.transform?.opacity))) node.opacity = clamp(sm.transform.opacity, 0, 1);
  if ('clipsContent' in node && sm.clip?.clipsContent != null) node.clipsContent = !!sm.clip.clipsContent;

  if ('appendChild' in node) {
    for (const childSm of sm.children || []) node.appendChild(await createNode(childSm, sm.geometry, assets));
    applyLayoutHint(node, sm);
  }
  return node;
}

function applyLayoutHint(frame, sm) {
  const h = sm.layout?.figmaHint;
  if (!h || !['AUTO','GRID'].includes(h.type)) return;
  try {
    if (h.type === 'GRID') {
      frame.layoutMode = 'GRID';
      if (Array.isArray(h.columns)) frame.gridColumnSizes = h.columns.map(gridTrack);
      if (Array.isArray(h.rows)) frame.gridRowSizes = h.rows.map(gridTrack);
      if (Number.isFinite(h.columnGap)) frame.gridColumnGap = Math.max(0, h.columnGap);
      if (Number.isFinite(h.rowGap)) frame.gridRowGap = Math.max(0, h.rowGap);
      // Child grid spans/positions belong in the production adapter after typings/runtime verification.
    } else {
      frame.layoutMode = h.direction === 'vertical' ? 'VERTICAL' : 'HORIZONTAL';
      if (h.wrap) frame.layoutWrap = 'WRAP';
      if (Number.isFinite(h.gap)) frame.itemSpacing = Math.max(0, h.gap);
      if (h.primaryAlign && ['MIN','MAX','CENTER','SPACE_BETWEEN'].includes(h.primaryAlign)) frame.primaryAxisAlignItems = h.primaryAlign;
      if (h.counterAlign && ['MIN','MAX','CENTER','BASELINE'].includes(h.counterAlign)) frame.counterAxisAlignItems = h.counterAlign;
      const p = h.padding || {};
      frame.paddingTop = Math.max(0, Number(p.top || 0)); frame.paddingRight = Math.max(0, Number(p.right || 0));
      frame.paddingBottom = Math.max(0, Number(p.bottom || 0)); frame.paddingLeft = Math.max(0, Number(p.left || 0));
    }
    if (sm.sizing?.horizontal && ['FIXED','HUG','FILL'].includes(sm.sizing.horizontal)) frame.layoutSizingHorizontal = sm.sizing.horizontal;
    if (sm.sizing?.vertical && ['FIXED','HUG','FILL'].includes(sm.sizing.vertical)) frame.layoutSizingVertical = sm.sizing.vertical;
    for (const [field, value] of [['minWidth',sm.sizing?.minWidth],['maxWidth',sm.sizing?.maxWidth],['minHeight',sm.sizing?.minHeight],['maxHeight',sm.sizing?.maxHeight]]) {
      if (field in frame && value != null && Number.isFinite(Number(value))) frame[field] = Math.max(0, Number(value));
    }
  } catch (e) {
    frame.setPluginData('sitemirrorLayoutWarning', String(e?.message || e));
    // Production: restore measured absolute geometry and log a typed rollback diagnostic.
    try { frame.layoutMode = 'NONE'; } catch {}
  }
}

function gridTrack(t) {
  const type = String(t?.type || '').toUpperCase();
  if (type === 'FIXED') return { type:'FIXED', value: Math.max(0, Number(t.value || 0)) };
  if (type === 'FLEX') return { type:'FLEX', value: Math.max(0.0001, Number(t.value || 1)) };
  return { type:'HUG' };
}

async function createText(sm) {
  const t = figma.createText();
  const text = sm.text || {}; const base = text.base || {};
  const font = await resolveFont(base.font || base);
  await figma.loadFontAsync(font);
  t.fontName = font; t.characters = String(text.characters || '');
  if (Number.isFinite(Number(base.fontSize))) t.fontSize = Math.max(1, Number(base.fontSize));
  if (base.color) t.fills = [solidPaint(base.color)].filter(Boolean);
  if (base.align && ['LEFT','CENTER','RIGHT','JUSTIFIED'].includes(base.align)) t.textAlignHorizontal = base.align;
  if (base.textWrapStyle && ['AUTO','BALANCE'].includes(base.textWrapStyle)) t.textWrapStyle = base.textWrapStyle;
  if (Number.isFinite(Number(base.paragraphSpacing))) t.paragraphSpacing = Math.max(0, Number(base.paragraphSpacing));
  if (Number.isFinite(Number(base.paragraphIndent))) t.paragraphIndent = Number(base.paragraphIndent);
  if (text.autoResize && ['NONE','WIDTH_AND_HEIGHT','HEIGHT','TRUNCATE'].includes(text.autoResize)) t.textAutoResize = text.autoResize;

  for (const run of text.runs || []) {
    const start = Math.max(0, Math.min(t.characters.length, Number(run.start || 0)));
    const end = Math.max(start, Math.min(t.characters.length, Number(run.end || 0)));
    if (end <= start) continue;
    const s = run.style || {};
    try {
      if (s.font) { const rf = await resolveFont(s.font); await figma.loadFontAsync(rf); t.setRangeFontName(start, end, rf); }
      if (Number.isFinite(Number(s.fontSize))) t.setRangeFontSize(start, end, Math.max(1, Number(s.fontSize)));
      if (s.color) { const p = solidPaint(s.color); if (p) t.setRangeFills(start, end, [p]); }
      if (run.hyperlink?.url) t.setRangeHyperlink(start, end, { type:'URL', value:String(run.hyperlink.url) });
      if (Number.isFinite(Number(s.paragraphSpacing))) t.setRangeParagraphSpacing(start, end, Math.max(0, Number(s.paragraphSpacing)));
      if (Number.isFinite(Number(s.paragraphIndent))) t.setRangeParagraphIndent(start, end, Number(s.paragraphIndent));
      if (s.textWrapStyle && ['AUTO','BALANCE'].includes(s.textWrapStyle)) t.setRangeTextWrapStyle(start, end, s.textWrapStyle);
    } catch (e) { t.setPluginData('sitemirrorTextWarning', String(e?.message || e).slice(0, 500)); }
  }
  return t;
}

function applyPaints(node, paints, assets) {
  if (!('fills' in node)) return;
  const out = [];
  for (const p of paints) {
    if (p.type === 'SOLID') { const sp = solidPaint(p.color, p.opacity); if (sp) out.push(sp); }
    else if (p.type === 'IMAGE') {
      const asset = assets[p.assetRef]; const bytes = toBytes(asset);
      if (!bytes) continue;
      const image = figma.createImage(bytes);
      const scaleMode = imageScaleMode(p.fit);
      out.push({ type:'IMAGE', imageHash:image.hash, scaleMode, opacity: clamp(p.opacity ?? 1,0,1) });
    } else if (['LINEAR_GRADIENT','RADIAL_GRADIENT','ANGULAR_GRADIENT','DIAMOND_GRADIENT'].includes(p.type)) {
      const gp = gradientPaint(p); if (gp) out.push(gp);
    }
  }
  node.fills = out;
}

function gradientPaint(p) {
  const map = { LINEAR_GRADIENT:'GRADIENT_LINEAR', RADIAL_GRADIENT:'GRADIENT_RADIAL', ANGULAR_GRADIENT:'GRADIENT_ANGULAR', DIAMOND_GRADIENT:'GRADIENT_DIAMOND' };
  const stops = (p.stops || []).map(s => { const c = color(s.color); return c ? { position:clamp(s.position,0,1), color:c } : null; }).filter(Boolean);
  if (stops.length < 2) return null;
  return { type:map[p.type], gradientStops:stops, gradientTransform:p.transform || [[1,0,0],[0,1,0]], opacity:clamp(p.opacity ?? 1,0,1) };
}

function applyEffects(node, effects) {
  if (!('effects' in node)) return;
  const out = [];
  for (const e of effects) {
    const c = color(e.color || 'rgba(0,0,0,.25)');
    if (e.type === 'DROP_SHADOW' || e.type === 'INNER_SHADOW') out.push({ type:e.type, visible:true, blendMode:'NORMAL', color:c || {r:0,g:0,b:0,a:.25}, offset:{x:Number(e.x||0),y:Number(e.y||0)}, radius:Math.max(0,Number(e.blur||0)), spread:Math.max(0,Number(e.spread||0)) });
    else if (e.type === 'LAYER_BLUR' || e.type === 'BACKGROUND_BLUR') out.push({ type:e.type, visible:true, radius:Math.max(0,Number(e.radius||0)) });
  }
  node.effects = out;
}

function applyRadii(node, b) {
  if (!('topLeftRadius' in node)) return;
  const r = b.radius || {};
  node.topLeftRadius=Math.max(0,Number(r.topLeft||0)); node.topRightRadius=Math.max(0,Number(r.topRight||0));
  node.bottomRightRadius=Math.max(0,Number(r.bottomRight||0)); node.bottomLeftRadius=Math.max(0,Number(r.bottomLeft||0));
}

function imageScaleMode(fit) {
  const v = String(fit || 'cover').toLowerCase();
  if (v === 'contain' || v === 'scale-down') return 'FIT';
  if (v === 'tile') return 'TILE';
  // cover maps to FILL. CSS object-fit:fill has no exact non-uniform ImagePaint mode and must be handled by capture/fallback policy.
  return 'FILL';
}

function toBytes(asset) {
  if (!asset) return null;
  if (asset instanceof Uint8Array) return asset;
  if (Array.isArray(asset.bytes)) return new Uint8Array(asset.bytes);
  if (typeof asset.base64 === 'string') { try { return figma.base64Decode(asset.base64); } catch {} }
  return null;
}

function sanitizeSvg(svg) {
  // Starter defense-in-depth only. Production must use the parsed allow-list sanitizer specified in SECURITY_THREAT_MODEL.md.
  return String(svg || '').replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'').replace(/\son[a-z]+\s*=\s*(['"])[\s\S]*?\1/gi,'').replace(/(?:href|xlink:href)\s*=\s*(['"])\s*(?:javascript:|https?:|data:text\/html)[\s\S]*?\1/gi,'');
}

async function resolveFont(f) {
  const family = String(f.family || f.fontFamily || 'Inter').split(',')[0].trim().replace(/^['"]|['"]$/g,'') || 'Inter';
  const style = String(f.style || f.fontStyle || 'Regular');
  if (!availableFontsPromise) availableFontsPromise = figma.listAvailableFontsAsync();
  const fonts = await availableFontsPromise;
  const exact = fonts.find(x => x.fontName.family.toLowerCase() === family.toLowerCase() && x.fontName.style.toLowerCase() === style.toLowerCase());
  if (exact) return exact.fontName;
  const familyAny = fonts.find(x => x.fontName.family.toLowerCase() === family.toLowerCase());
  return familyAny?.fontName || { family:'Inter', style:'Regular' };
}

function solidPaint(input, opacity) { const c=color(input); return c ? {type:'SOLID',color:{r:c.r,g:c.g,b:c.b},opacity:clamp(opacity ?? c.a,0,1)} : null; }
function color(input) {
  if (input && typeof input === 'object' && Number.isFinite(input.r)) return {r:clamp(input.r,0,1),g:clamp(input.g,0,1),b:clamp(input.b,0,1),a:clamp(input.a ?? 1,0,1)};
  const s=String(input||'').trim().toLowerCase(); if (!s || s==='transparent') return null;
  let m=s.match(/^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:\s*[,/]\s*([\d.]+%?))?\s*\)$/);
  if(m){const a=m[4]==null?1:(String(m[4]).endsWith('%')?parseFloat(m[4])/100:Number(m[4]));return{r:clamp(Number(m[1])/255,0,1),g:clamp(Number(m[2])/255,0,1),b:clamp(Number(m[3])/255,0,1),a:clamp(a,0,1)}}
  m=s.match(/^#([0-9a-f]{3,8})$/i); if(m){let h=m[1];if(h.length===3||h.length===4)h=h.split('').map(c=>c+c).join('');if(h.length===6)h+='ff';if(h.length===8)return{r:parseInt(h.slice(0,2),16)/255,g:parseInt(h.slice(2,4),16)/255,b:parseInt(h.slice(4,6),16)/255,a:parseInt(h.slice(6,8),16)/255}}
  return null;
}
function resizeSafe(n,w,h){try{n.resize(Math.max(.01,Number(w||.01)),Math.max(.01,Number(h||.01)))}catch{}}
function clamp(v,min,max){return Math.max(min,Math.min(max,Number(v)))}
function safeName(v){return String(v||'Layer').replace(/[\u0000-\u001f]/g,' ').slice(0,220)}
