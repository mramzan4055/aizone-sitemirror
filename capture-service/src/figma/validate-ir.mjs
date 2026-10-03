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

const NODE_KINDS = new Set(['FRAME','TEXT','IMAGE','VECTOR','SHAPE','RASTER_FALLBACK','MEDIA']);
const QA_CLASSIFICATIONS = new Set(['NATIVE_EXACT','NATIVE_WITH_TOLERANCE','APPROXIMATED_WARNED','RASTER_FALLBACK','SKIPPED_NONVISUAL','ERROR','UNKNOWN']);
const SAFE_EXTERNAL_SCHEMES = /^(https?:|mailto:|tel:)/i;

export function validateSmfigV2(doc, opts = {}) {
  const limits = { ...DEFAULT_LIMITS, ...(opts.limits || {}) };
  const errors = [];
  const warnings = [];
  if (!doc || typeof doc !== 'object' || Array.isArray(doc)) return result(['Document must be an object'], warnings, 0);

  let jsonBytes = 0;
  try {
    jsonBytes = Buffer.byteLength(JSON.stringify(doc), 'utf8');
    if (jsonBytes > limits.maxJsonBytes) errors.push(`JSON byte limit exceeded (${limits.maxJsonBytes})`);
  } catch {
    errors.push('Document must be JSON serializable');
  }

  if (doc.format !== 'SITEMIRROR_FIGMA') errors.push('format must be SITEMIRROR_FIGMA');
  if (doc.version !== 2) errors.push('version must be 2');
  if (!String(doc.engineVersion || '').trim()) errors.push('engineVersion is required');
  if (!String(doc.projectId || '').trim() || String(doc.projectId).length > 240) errors.push('projectId is required and must be <= 240 chars');
  if (!Number.isSafeInteger(Number(doc.captureRevision)) || Number(doc.captureRevision) < 1) errors.push('captureRevision must be a positive safe integer');
  if (!Array.isArray(doc.screens) || doc.screens.length === 0) errors.push('screens must be a non-empty array');
  if (doc.screens?.length > limits.maxScreens) errors.push(`screen limit exceeded (${limits.maxScreens})`);

  const screenIds = new Set();
  const nodeIds = new Set();
  let nodes = 0;
  let textChars = 0;

  const walk = (node, depth, nodePath) => {
    if (!node || typeof node !== 'object' || Array.isArray(node)) { errors.push(`${nodePath}: invalid node`); return; }
    nodes++;
    if (nodes > limits.maxNodes) { errors.push(`node limit exceeded (${limits.maxNodes})`); return; }
    if (depth > limits.maxDepth) { errors.push(`${nodePath}: depth limit exceeded (${limits.maxDepth})`); return; }
    const id = String(node.captureId || '');
    if (!/^node_[a-f0-9]{12,64}$/i.test(id)) errors.push(`${nodePath}: invalid captureId`);
    else if (nodeIds.has(id)) errors.push(`${nodePath}: duplicate node captureId ${id}`);
    else nodeIds.add(id);
    if (!NODE_KINDS.has(node.kind)) errors.push(`${nodePath}: unsupported kind ${String(node.kind)}`);
    validateRect(node.geometry, `${nodePath}.geometry`, errors);
    if (!Array.isArray(node.children)) errors.push(`${nodePath}.children must be an array`);
    const chars = node.text?.characters;
    if (typeof chars === 'string') {
      textChars += chars.length;
      if (textChars > limits.maxTextChars) errors.push(`text character limit exceeded (${limits.maxTextChars})`);
    }
    const cls = node.qa?.classification;
    if (cls != null && !QA_CLASSIFICATIONS.has(String(cls))) errors.push(`${nodePath}: invalid qa.classification ${String(cls)}`);
    validatePaints(node.paints, `${nodePath}.paints`, errors, warnings);
    validateInteractionList(node, errors, warnings);
    for (const [i, child] of (node.children || []).entries()) walk(child, depth + 1, `${nodePath}.children[${i}]`);
  };

  for (const [i, screen] of (doc.screens || []).entries()) {
    const p = `screens[${i}]`;
    if (!screen || typeof screen !== 'object') { errors.push(`${p}: invalid screen`); continue; }
    const sid = String(screen.captureId || '');
    if (!/^screen_[a-f0-9]{12,64}$/i.test(sid)) errors.push(`${p}: invalid captureId`);
    else if (screenIds.has(sid)) errors.push(`${p}: duplicate screen captureId ${sid}`);
    else screenIds.add(sid);
    if (!String(screen.route || '').trim() || String(screen.route).length > 4096) errors.push(`${p}: route is required and must be <= 4096 chars`);
    const w = Number(screen.viewport?.width), h = Number(screen.viewport?.height);
    if (!(w > 0 && Number.isFinite(w)) || !(h > 0 && Number.isFinite(h))) errors.push(`${p}: invalid viewport`);
    if (w > 20000 || h > 20000) errors.push(`${p}: viewport exceeds safety bounds`);
    walk(screen.root, 0, `${p}.root`);
  }

  validateAssets(doc.assets, limits, errors, warnings);
  validateTokens(doc.tokens, errors, warnings);
  return result([...new Set(errors)], [...new Set(warnings)], nodes, { jsonBytes, textChars, screens: screenIds.size, nodes: nodeIds.size });
}

function validateRect(rect, p, errors) {
  if (!rect || typeof rect !== 'object') { errors.push(`${p}: missing rect`); return; }
  for (const k of ['x','y','width','height']) if (!Number.isFinite(Number(rect[k]))) errors.push(`${p}.${k}: must be finite`);
  if (Number(rect.width) < 0 || Number(rect.height) < 0) errors.push(`${p}: width/height must be >= 0`);
  if (Math.abs(Number(rect.x)) > 1e8 || Math.abs(Number(rect.y)) > 1e8 || Number(rect.width) > 1e7 || Number(rect.height) > 1e7) errors.push(`${p}: geometry exceeds safety bounds`);
}

function validatePaints(paints, p, errors, warnings) {
  if (paints == null) return;
  if (!Array.isArray(paints)) { errors.push(`${p}: must be an array`); return; }
  if (paints.length > 64) errors.push(`${p}: paint limit exceeded (64)`);
  for (const [i, paint] of paints.entries()) {
    if (!paint || typeof paint !== 'object') { errors.push(`${p}[${i}]: invalid paint`); continue; }
    if (String(paint.scaleMode || '').toUpperCase() === 'STRETCH' || String(paint.fit || '').toUpperCase() === 'STRETCH') errors.push(`${p}[${i}]: STRETCH image mode is forbidden`);
    if (paint.assetRef != null && !/^asset_[a-f0-9]{12,64}$/i.test(String(paint.assetRef))) warnings.push(`${p}[${i}]: unusual assetRef`);
  }
}

function validateAssets(assets, limits, errors, warnings) {
  if (assets == null) return;
  if (typeof assets !== 'object' || Array.isArray(assets)) { errors.push('assets must be an object'); return; }
  const entries = Object.entries(assets);
  if (entries.length > limits.maxAssets) errors.push(`asset limit exceeded (${limits.maxAssets})`);
  let total = 0;
  for (const [id, a] of entries) {
    if (!/^asset_[a-f0-9]{12,64}$/i.test(id)) errors.push(`asset ${id}: invalid id`);
    if (!a || typeof a !== 'object' || Array.isArray(a)) { errors.push(`asset ${id}: invalid`); continue; }
    const bytes = Number(a.byteLength ?? a.length ?? 0);
    if (!Number.isSafeInteger(bytes) || bytes < 0) errors.push(`asset ${id}: invalid byteLength`);
    else {
      total += bytes;
      if (bytes > limits.maxAssetBytesEach) errors.push(`asset ${id}: too large`);
    }
    if (a.sha256 != null && !/^[a-f0-9]{64}$/i.test(String(a.sha256))) errors.push(`asset ${id}: invalid sha256`);
    if (a.mime && !/^(image|video|font|audio)\//i.test(String(a.mime)) && !/^application\/(octet-stream|font)/i.test(String(a.mime))) warnings.push(`asset ${id}: unusual MIME ${a.mime}`);
  }
  if (total > limits.maxAssetBytesTotal) errors.push(`total asset byte limit exceeded (${limits.maxAssetBytesTotal})`);
}

function validateTokens(tokens, errors, warnings) {
  if (tokens == null) return;
  if (typeof tokens !== 'object' || Array.isArray(tokens)) { errors.push('tokens must be an object'); return; }
  const modes = tokens.modes;
  if (modes != null && (!Array.isArray(modes) || modes.length > 64)) errors.push('tokens.modes must be an array of <= 64 entries');
  if (Array.isArray(modes)) {
    const names = new Set();
    for (const mode of modes) {
      const name = String(mode || '').trim();
      if (!name || name.length > 120) errors.push('tokens.modes contains an invalid name');
      else if (names.has(name)) warnings.push(`duplicate token mode ${name}`);
      else names.add(name);
    }
  }
}

function validateInteractionList(node, errors, warnings) {
  const allowedActions = new Set(['NAVIGATE_ROUTE','OPEN_URL','SCROLL_TO','OPEN_OVERLAY','CLOSE_OVERLAY','CHANGE_OBSERVED_VARIANT']);
  if (node.interactions != null && !Array.isArray(node.interactions)) { errors.push(`node ${node.captureId}: interactions must be an array`); return; }
  if ((node.interactions || []).length > 64) errors.push(`node ${node.captureId}: interaction limit exceeded (64)`);
  for (const action of node.interactions || []) {
    if (!allowedActions.has(action?.action)) errors.push(`node ${node.captureId}: unsupported interaction ${String(action?.action)}`);
    if (action?.action === 'OPEN_URL') {
      const u = String(action.url || '');
      if (!SAFE_EXTERNAL_SCHEMES.test(u)) errors.push(`node ${node.captureId}: unsafe external URL scheme`);
      if (u.length > 8192) errors.push(`node ${node.captureId}: external URL is too long`);
    }
  }
}

function result(errors, warnings, nodeCount, stats = {}) {
  return { ok: errors.length === 0, errors, warnings, nodeCount, stats };
}

export { DEFAULT_LIMITS };
