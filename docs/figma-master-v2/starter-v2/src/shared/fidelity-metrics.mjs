export function summarizeFidelity(records = []) {
  let visibleArea = 0, rasterArea = 0, textChars = 0, editableTextChars = 0, vectors = 0, substitutedFonts = 0;
  const classifications = {};
  for (const r of records) {
    const area = Math.max(0, Number(r?.width || 0)) * Math.max(0, Number(r?.height || 0));
    if (r?.visible !== false) visibleArea += area;
    if (r?.classification === 'RASTER_FALLBACK') rasterArea += area;
    classifications[r?.classification || 'UNKNOWN'] = (classifications[r?.classification || 'UNKNOWN'] || 0) + 1;
    textChars += Math.max(0, Number(r?.textChars || 0));
    editableTextChars += Math.max(0, Number(r?.editableTextChars || 0));
    vectors += Math.max(0, Number(r?.vectorCount || 0));
    substitutedFonts += Math.max(0, Number(r?.fontSubstitutions || 0));
  }
  return {
    visibleArea,
    rasterArea,
    rasterAreaPct: visibleArea ? rasterArea / visibleArea * 100 : 0,
    textChars,
    editableTextChars,
    editableTextPct: textChars ? editableTextChars / textChars * 100 : 100,
    vectorCount: vectors,
    fontSubstitutions: substitutedFonts,
    classifications
  };
}

export function geometryDelta(reference, actual) {
  const keys = ['x','y','width','height'];
  const deltas = keys.map(k => Math.abs(Number(reference?.[k] || 0) - Number(actual?.[k] || 0)));
  return { mean: deltas.reduce((a,b)=>a+b,0)/deltas.length, max: Math.max(...deltas), byField: Object.fromEntries(keys.map((k,i)=>[k,deltas[i]])) };
}
