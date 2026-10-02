import { createHmac, randomBytes, timingSafeEqual } from 'node:crypto';
import { stableStringify } from '../shared/canonical.mjs';

export const LIVE_PROTOCOL = 'SMFIG_LIVE_LINK';
export const LIVE_VERSION = 1;
export const MAX_MESSAGE_BYTES = 16 * 1024 * 1024;

export function newPairingSecret(bytes = 32) { return randomBytes(bytes).toString('base64url'); }

export function signEnvelope(envelope, secret) {
  const unsigned = { ...envelope };
  delete unsigned.mac;
  const mac = createHmac('sha256', secret).update(stableStringify(unsigned)).digest('base64url');
  return { ...unsigned, mac };
}

export function verifyEnvelope(envelope, secret, state = {}) {
  const errors = [];
  if (!envelope || typeof envelope !== 'object') return { ok: false, errors: ['invalid envelope'] };
  if (envelope.protocol !== LIVE_PROTOCOL || envelope.version !== LIVE_VERSION) errors.push('protocol/version mismatch');
  if (!envelope.sessionId || envelope.sessionId !== state.sessionId) errors.push('session mismatch');
  if (!Number.isSafeInteger(envelope.seq) || envelope.seq <= Number(state.lastSeq ?? -1)) errors.push('stale/replayed sequence');
  if (state.projectId && envelope.projectId !== state.projectId) errors.push('project mismatch');
  const unsigned = { ...envelope }; const provided = String(unsigned.mac || ''); delete unsigned.mac;
  const expected = createHmac('sha256', secret).update(stableStringify(unsigned)).digest('base64url');
  if (!safeStringEqual(provided, expected)) errors.push('bad MAC');
  const bytes = Buffer.byteLength(stableStringify(envelope));
  if (bytes > MAX_MESSAGE_BYTES) errors.push('message too large');
  return { ok: errors.length === 0, errors, nextState: errors.length ? state : { ...state, lastSeq: envelope.seq } };
}

function safeStringEqual(a, b) {
  const aa = Buffer.from(a), bb = Buffer.from(b);
  return aa.length === bb.length && timingSafeEqual(aa, bb);
}
