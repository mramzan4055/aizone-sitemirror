import { stableId } from './stable-id.mjs';

export function buildCssVariableGraph(variableMap = {}) {
  const nodes = {};
  for (const [name, value] of Object.entries(variableMap)) {
    const raw = String(value ?? '');
    const refs = [...raw.matchAll(/var\(\s*(--[\w-]+)/g)].map(m => m[1]);
    nodes[name] = { name, raw, refs: [...new Set(refs)].sort() };
  }
  return nodes;
}

export function detectVariableCycles(graph) {
  const state = new Map(), stack = [], cycles = [];
  const visit = n => {
    const s = state.get(n) || 0;
    if (s === 1) { const i = stack.indexOf(n); cycles.push(stack.slice(i).concat(n)); return; }
    if (s === 2) return;
    state.set(n, 1); stack.push(n);
    for (const r of graph[n]?.refs || []) if (graph[r]) visit(r);
    stack.pop(); state.set(n, 2);
  };
  for (const n of Object.keys(graph)) visit(n);
  return cycles;
}

export function inferRepeatedTokens(values, { minCount = 3 } = {}) {
  const map = new Map();
  for (const item of values || []) {
    const value = normalizeLiteral(item?.value ?? item);
    if (!value) continue;
    const arr = map.get(value) || [];
    arr.push(item?.source ?? null); map.set(value, arr);
  }
  return [...map.entries()]
    .filter(([, evidence]) => evidence.length >= minCount)
    .map(([value, evidence]) => ({
      id: stableId('token', { value }),
      value,
      count: evidence.length,
      evidence,
      confidence: Math.min(0.98, 0.55 + Math.log2(evidence.length) * 0.08),
      status: 'SUGGESTED'
    }))
    .sort((a, b) => b.count - a.count || a.value.localeCompare(b.value));
}

function normalizeLiteral(v) {
  if (v == null) return '';
  return String(v).trim().replace(/\s+/g, ' ');
}
