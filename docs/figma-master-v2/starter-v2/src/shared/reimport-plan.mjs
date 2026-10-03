import { deepEqualCanonical } from './canonical.mjs';

export const MERGE_MODES = Object.freeze({ SMART: 'SMART', STRICT: 'STRICT', REPLACE: 'REPLACE' });

export function planFieldMerge({ base, current, incoming, mode = MERGE_MODES.SMART, equal = deepEqualCanonical }) {
  const currentChanged = !equal(current, base);
  const sourceChanged = !equal(incoming, base);
  if (equal(current, incoming)) return { action: 'NOOP', conflict: false };
  if (mode === MERGE_MODES.REPLACE || mode === MERGE_MODES.STRICT) return { action: 'APPLY_SOURCE', conflict: currentChanged && sourceChanged };
  if (!currentChanged && sourceChanged) return { action: 'APPLY_SOURCE', conflict: false };
  if (currentChanged && !sourceChanged) return { action: 'PRESERVE_USER', conflict: false };
  if (currentChanged && sourceChanged) return { action: 'CONFLICT', conflict: true };
  return { action: 'NOOP', conflict: false };
}

export function planNodeUpdate({ base = {}, current = {}, incoming = {}, managedFields = [], mode = MERGE_MODES.SMART }) {
  const fields = {};
  const conflicts = [];
  for (const path of managedFields) {
    const plan = planFieldMerge({ base: getPath(base, path), current: getPath(current, path), incoming: getPath(incoming, path), mode });
    fields[path] = plan;
    if (plan.conflict) conflicts.push(path);
  }
  return { fields, conflicts, hasConflict: conflicts.length > 0 };
}

export function getPath(obj, path) {
  return String(path).split('.').filter(Boolean).reduce((v, k) => v == null ? undefined : v[k], obj);
}

export function setPath(obj, path, value) {
  const parts = String(path).split('.').filter(Boolean);
  let p = obj;
  for (let i = 0; i < parts.length - 1; i++) p = p[parts[i]] ??= {};
  p[parts.at(-1)] = value;
  return obj;
}
