import { createHash } from 'node:crypto';
import { stableStringify } from './canonical.mjs';

const MAGIC = Buffer.from([0x53,0x4d,0x46,0x49,0x47,0x32,0x00,0x00]); // SMFIG2\0\0
const MAX_HEADER = 128 * 1024 * 1024;
const MAX_ASSETS = 20000;
const MAX_TOTAL_ASSET_BYTES = 1024 * 1024 * 1024;

export function packSmfigBundle(document, assets = {}) {
  const normalized = normalizeAssets(assets);
  if (normalized.length > MAX_ASSETS) throw new Error('Asset count limit exceeded');
  let offset = 0;
  const table = [];
  const chunks = [];
  for (const a of normalized) {
    const bytes = Buffer.from(a.bytes);
    const sha256 = hash(bytes);
    table.push({ id: a.id, mime: a.mime || 'application/octet-stream', offset, length: bytes.length, sha256 });
    chunks.push(bytes);
    offset += bytes.length;
    if (offset > MAX_TOTAL_ASSET_BYTES) throw new Error('Asset byte limit exceeded');
  }
  const headerObj = { bundleVersion: 1, document, assets: table };
  const header = Buffer.from(stableStringify(headerObj), 'utf8');
  if (header.length > MAX_HEADER) throw new Error('Header too large');
  const len = Buffer.alloc(4); len.writeUInt32BE(header.length, 0);
  return Buffer.concat([MAGIC, len, header, ...chunks]);
}

export function unpackSmfigBundle(input, opts = {}) {
  const buf = Buffer.from(input);
  const maxHeader = opts.maxHeaderBytes ?? MAX_HEADER;
  const maxTotal = opts.maxTotalAssetBytes ?? MAX_TOTAL_ASSET_BYTES;
  if (buf.length < 12 || !buf.subarray(0, 8).equals(MAGIC)) throw new Error('Invalid SMFIG v2 bundle magic');
  const headerLen = buf.readUInt32BE(8);
  if (headerLen <= 0 || headerLen > maxHeader || 12 + headerLen > buf.length) throw new Error('Invalid bundle header length');
  const header = JSON.parse(buf.subarray(12, 12 + headerLen).toString('utf8'));
  if (header.bundleVersion !== 1 || !Array.isArray(header.assets)) throw new Error('Unsupported bundle header');
  if (header.assets.length > MAX_ASSETS) throw new Error('Asset count limit exceeded');
  const assetRegion = 12 + headerLen;
  const assets = {};
  let total = 0;
  const seen = new Set();
  for (const entry of header.assets) {
    if (!entry || typeof entry !== 'object' || seen.has(entry.id)) throw new Error('Invalid/duplicate asset entry');
    seen.add(entry.id);
    const off = Number(entry.offset), length = Number(entry.length);
    if (!Number.isSafeInteger(off) || off < 0 || !Number.isSafeInteger(length) || length < 0) throw new Error(`Invalid asset bounds: ${entry.id}`);
    const start = assetRegion + off, end = start + length;
    if (end > buf.length) throw new Error(`Asset out of bounds: ${entry.id}`);
    total += length;
    if (total > maxTotal) throw new Error('Asset byte limit exceeded');
    const bytes = buf.subarray(start, end);
    if (entry.sha256 !== hash(bytes)) throw new Error(`Asset hash mismatch: ${entry.id}`);
    assets[entry.id] = { mime: entry.mime, bytes: Buffer.from(bytes), sha256: entry.sha256 };
  }
  return { document: header.document, assets, header };
}

function normalizeAssets(assets) {
  const entries = Array.isArray(assets)
    ? assets.map(x => [x.id, x])
    : Object.entries(assets || {});
  return entries.map(([id, a]) => ({ id: String(id), mime: a.mime, bytes: a.bytes ?? a.data ?? a.buffer ?? [] }))
    .sort((a, b) => a.id.localeCompare(b.id));
}

function hash(bytes) { return createHash('sha256').update(bytes).digest('hex'); }

export const BUNDLE_MAGIC = MAGIC;
