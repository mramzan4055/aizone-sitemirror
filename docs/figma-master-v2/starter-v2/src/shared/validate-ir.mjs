const DEFAULT_LIMITS = Object.freeze({
  maxJsonBytes: 64 * 1024 * 1024,
  maxScreens: 200,
  maxNodes: 150000,
  maxDepth: 128,
  maxTextChars: 2_000_000,
  maxAssets: 20000,
  maxAssetBytesEach: 100 * 1024 * 1024,
  maxAssetBytesTotal: 1024 * 1024 * 1024
});

export function validateSmfigV2(doc, opts = {}) {
  const limits = { ...DEFAULT_LIMITS, ...(opts.limits || {}) };
  const errors = [];
  const warnings = [];
  if (!doc || typeof doc !== 'object' || Array.isArray(doc)) return result(['Document must be an object'], warnings, 0);
  if (doc.format !== 'SITEMIRROR_FIGMA') errors.push('format must be SITEMIRROR_FIGMA');
  if (doc.version !== 2) errors.push('version must be 2');
  if (!String(doc.engineVersion || '').trim()) errors.push('engineVersion is required');
  if (!String(doc.projectId || '').trim()) errors.push('projectId is required');
  if (!Array.isArray(doc.screens) || doc.screens.length === 0) errors.push('screens must be a non-empty array');
  if (doc.screens?.length > limits.maxScreens) errors.push(`screen limit exceeded (${limits.maxScreens})`);

  const screenIds = new Set();
  const nodeIds = new Set();
  let nodes = 0;
  let textChars = 0;

  const walk = (node, depth, path) => {
    if (!node || typeof node !== 'object' || Array.isArray(node)) { errors.push(`${path}: invalid node`); return; }
    nodes++;
    if (nodes > limits.maxNodes) { errors.push(`node limit exceeded (${limits.maxNodes})`); return; }
    if (depth > limits.maxDepth) { errors.push(`${path}: depth limit exceeded (${limits.maxDepth})`); return; }
    const id = String(node.captureId || '');
    if (!/^node_[a-f0-9]{12,64}$/i.test(id)) errors.push(`${path}: invalid captureId`);
    else if (nodeIds.has(id)) errors.push(`${path}: duplicate node captureId ${id}`);
    else nodeIds.add(id);
    if (!['FRAME','TEXT','IMAGE','VECTOR','SHAPE','RASTER_FALLBACK','MEDIA'].includes(node.kind)) errors.push(`${path}: unsupported kind ${String(node.kind)}`);
    validateRect(node.geometry, `${path}.geometry`, errors);
    if (!Array.isArray(node.children)) errors.push(`${path}.children must be an array`);
    const chars = node.text?.characters;
    if (typeof chars === 'string') {
      textChars += chars.length;
      if (textChars > limits.maxTextChars) errors.push(`text character limit exceeded (${limits.maxTextChars})`);
    }
    for (const [i, child] of (node.children || []).entries()) walk(child, depth + 1, `${path}.children[${i}]`);
  };

  for (const [i, screen] of (doc.screens || []).entries()) {
    const p = `screens[${i}]`;
    if (!screen || typeof screen !== 'object') { errors.push(`${p}: invalid screen`); continue; }
    const sid = String(screen.captureId || '');
    if (!/^screen_[a-f0-9]{12,64}$/i.test(sid)) errors.push(`${p}: invalid captureId`);
    else if (screenIds.has(sid)) errors.push(`${p}: duplicate screen captureId ${sid}`);
    else screenIds.add(sid);
    if (!String(screen.route || '').trim()) errors.push(`${p}: route is required`);
    const w = Number(screen.viewport?.width), h = Number(screen.viewport?.height);
    if (!(w > 0 && Number.isFinite(w)) || !(h > 0 && Number.isFinite(h))) errors.push(`${p}: invalid viewport`);
    walk(screen.root, 0, `${p}.root`);
  }

  validateAssets(doc.assets, limits, errors, warnings);
  validateInteractions(doc, errors, warnings);
  return result([...new Set(errors)], [...new Set(warnings)], nodes, { textChars, screens: screenIds.size, nodes: nodeIds.size });
}

function validateRect(rect, path, errors) {
  if (!rect || typeof rect !== 'object') { errors.push(`${path}: missing rect`); return; }
  for (const k of ['x','y','width','height']) if (!Number.isFinite(Number(rect[k]))) errors.push(`${path}.${k}: must be finite`);
  if (Number(rect.width) < 0 || Number(rect.height) < 0) errors.push(`${path}: width/height must be >= 0`);
}

function validateAssets(assets, limits, errors, warnings) {
  if (assets == null) return;
  if (typeof assets !== 'object' || Array.isArray(assets)) { errors.push('assets must be an object'); return; }
  const entries = Object.entries(assets);
  if (entries.length > limits.maxAssets) errors.push(`asset limit exceeded (${limits.maxAssets})`);
  let total = 0;
  for (const [id, a] of entries) {
    if (!a || typeof a !== 'object') { errors.push(`asset ${id}: invalid`); continue; }
    const bytes = Number(a.byteLength ?? a.length ?? 0);
    if (Number.isFinite(bytes) && bytes >= 0) {
      total += bytes;
      if (bytes > limits.maxAssetBytesEach) errors.push(`asset ${id}: too large`);
    }
    if (a.mime && !/^(image|video|font)\//i.test(String(a.mime)) && !/^application\/(octet-stream|font)/i.test(String(a.mime))) warnings.push(`asset ${id}: unusual MIME ${a.mime}`);
  }
  if (total > limits.maxAssetBytesTotal) errors.push(`total asset byte limit exceeded (${limits.maxAssetBytesTotal})`);
}

function validateInteractions(doc, errors, warnings) {
  const allowedActions = new Set(['NAVIGATE_ROUTE','OPEN_URL','SCROLL_TO','OPEN_OVERLAY','CLOSE_OVERLAY','CHANGE_OBSERVED_VARIANT']);
  visit(doc, node => {
    for (const action of node.interactions || []) {
      if (!allowedActions.has(action?.action)) errors.push(`node ${node.captureId}: unsupported interaction ${String(action?.action)}`);
      if (action?.action === 'OPEN_URL') {
        const u = String(action.url || '');
        if (!/^(https?:|mailto:|tel:)/i.test(u)) warnings.push(`node ${node.captureId}: blocked/nonstandard external URL scheme`);
      }
    }
  });
}

function visit(doc, fn) {
  const walk = n => { if (!n) return; fn(n); for (const c of n.children || []) walk(c); };
  for (const s of doc.screens || []) walk(s.root);
}

function result(errors, warnings, nodeCount, stats = {}) {
  return { ok: errors.length === 0, errors, warnings, nodeCount, stats };
}

export { DEFAULT_LIMITS };
