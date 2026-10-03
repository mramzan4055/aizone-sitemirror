import { createHash } from 'node:crypto';
import { stableStringify } from './canonical.mjs';

export function sha256Hex(value) {
  return createHash('sha256').update(typeof value === 'string' || Buffer.isBuffer(value) ? value : stableStringify(value)).digest('hex');
}

export function stableId(prefix, identity, length = 24) {
  if (!/^[a-z][a-z0-9_]*$/i.test(prefix)) throw new Error('Invalid stable ID prefix');
  if (length < 12 || length > 64) throw new Error('Stable ID length must be 12..64');
  return `${prefix}_${sha256Hex(identity).slice(0, length)}`;
}

export function screenCaptureId({ projectId, route, viewport, theme = 'default', state = 'default' }) {
  return stableId('screen', {
    projectId: String(projectId),
    route: canonicalRoute(route),
    viewport: { width: Number(viewport?.width || 0), height: Number(viewport?.height || 0), dpr: Number(viewport?.dpr || 1) },
    theme: String(theme || 'default'),
    state: String(state || 'default')
  });
}

export function nodeCaptureId({ projectId, screenContext, sourceIdentity }) {
  return stableId('node', {
    projectId: String(projectId),
    screenContext,
    sourceIdentity: sanitizeIdentity(sourceIdentity)
  });
}

export function canonicalRoute(route) {
  const raw = String(route || '/').trim() || '/';
  try {
    const u = new URL(raw, 'https://sitemirror.invalid');
    const query = [...u.searchParams.entries()].sort(([a, av], [b, bv]) => a.localeCompare(b) || av.localeCompare(bv));
    const qs = new URLSearchParams(query).toString();
    return `${u.pathname || '/'}${qs ? `?${qs}` : ''}${u.hash || ''}`;
  } catch {
    return raw;
  }
}

export function sanitizeIdentity(input) {
  const value = structuredCloneSafe(input ?? {});
  scrub(value);
  return value;
}

function structuredCloneSafe(v) {
  return JSON.parse(JSON.stringify(v));
}

function scrub(value) {
  if (!value || typeof value !== 'object') return;
  for (const key of Object.keys(value)) {
    if (/password|passwd|secret|token|cookie|authorization|session(storage)?|localstorage|value$/i.test(key)) {
      delete value[key];
      continue;
    }
    if (typeof value[key] === 'string' && value[key].length > 512) value[key] = value[key].slice(0, 512);
    scrub(value[key]);
  }
}
