import { createHash } from 'node:crypto';
import path from 'node:path';
import { pageKey, siteHost } from './security.mjs';

export const hash = s => createHash('sha256').update(String(s)).digest('hex').slice(0, 16);

const SERVER_PAGE_EXT = /\.(?:html?|php|asp|aspx|jsp)$/i;
const WINDOWS_RESERVED = /^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\..*)?$/i;
const TRACKING_QUERY = /^(?:utm_[a-z0-9_]+|gclid|fbclid|msclkid|mc_cid|mc_eid|_ga|_gl)$/i;

function decodeSegment(value) {
  try { return decodeURIComponent(value); } catch { return value; }
}

/** Filesystem-safe, readable URL segment. Keeps Unicode and encodes only characters a file system cannot represent. */
export function cleanSegment(value) {
  const source = decodeSegment(String(value || '')).normalize('NFKC');
  let out = source.replace(/[\u0000-\u001f<>:"/\\|?*]/g, ch => `~${ch.codePointAt(0).toString(16).toUpperCase().padStart(2, '0')}`);
  out = out.replace(/\s+/g, '-').replace(/-+/g, '-').replace(/^[. -]+|[. -]+$/g, '');
  if (!out) out = 'page';
  if (WINDOWS_RESERVED.test(out)) out = '_' + out;
  if (out.length > 90) out = `${out.slice(0, 80)}~${hash(source).slice(0, 8)}`;
  return out;
}

/** Stable readable suffix for meaningful query-string variants; tracking parameters are ignored. */
export function queryFolder(raw) {
  const u = raw instanceof URL ? raw : new URL(raw);
  const params = [...u.searchParams.entries()]
    .filter(([key]) => !TRACKING_QUERY.test(key))
    .sort(([ak, av], [bk, bv]) => ak.localeCompare(bk) || av.localeCompare(bv));
  if (!params.length) return '';
  let text = params.map(([k, v]) => `${cleanSegment(k)}-${cleanSegment(v || '1')}`).join('__');
  if (text.length > 140) text = `${text.slice(0, 128)}~${hash(text).slice(0, 8)}`;
  return `__query/${text || 'query'}`;
}

/**
 * Map a page URL to a clean static route.
 *   /                -> index.html
 *   /about/          -> about/index.html
 *   /services/web    -> services/web/index.html
 *   /search?q=design -> search/__query/q-design/index.html
 */
export function outputPath(url, root) {
  const u = new URL(url), r = new URL(root);
  if (pageKey(u.href) === pageKey(r.href)) return 'index.html';
  const parts = u.pathname.split('/').filter(Boolean).map(cleanSegment);
  if (parts.length) parts[parts.length - 1] = parts[parts.length - 1].replace(SERVER_PAGE_EXT, '') || 'page';
  const prefix = siteHost(u.hostname) === siteHost(r.hostname) ? [] : ['sites', cleanSegment(u.hostname)];
  const query = queryFolder(u);
  return path.posix.join(...prefix, ...(parts.length ? parts : ['page']), ...(query ? query.split('/') : []), 'index.html');
}

export function relative(from, to) {
  const s = path.posix.relative(path.posix.dirname(from), to);
  return s.startsWith('.') ? s : './' + s;
}

/**
 * Link from one exported page to another. The folders remain clean/readable, while keeping
 * `index.html` in the href makes the downloaded ZIP navigable even when opened directly with
 * file:// (where browsers do not reliably resolve directory URLs to index.html).
 */
export function pageHref(from, to) {
  return relative(from, to);
}

/** Resolve `requested` under `root`, refusing any path that escapes it. */
export function inside(root, requested) {
  const base = path.resolve(root);
  const resolved = path.resolve(base, String(requested || ''));
  if (resolved !== base && !resolved.startsWith(base + path.sep)) throw new Error('Invalid file path');
  return resolved;
}
