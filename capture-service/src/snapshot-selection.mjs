// Pick a single rendered DOM snapshot that is most likely to contain the complete page while
// still preferring the user's first viewport when it is materially equivalent.
export function snapshotCompletenessScore(row) {
  const m = row?.metrics || {};
  const hero = m.hero || {};
  return Number(m.textLength || row?.text?.length || 0)
    + Number(m.sections || 0) * 160
    + Number(m.images || 0) * 3
    + Number(m.svgs || 0) * 5
    + Number(m.videos || 0) * 25
    + Number(m.canvases || 0) * 25
    + Number(m.links || 0) * 2
    + Number(m.buttons || 0) * 5
    + Number(m.forms || 0) * 10
    + Number(m.navigation || 0) * 20
    + Number(m.sliders || 0) * 30
    + Number(m.reveals || 0) * 2
    + Number(hero.textLength || 0) * 0.15;
}

export function chooseCanonicalSnapshot(snapshots = [], preferredViewport = 'desktop') {
  const rows = snapshots.filter(x => x?.file);
  if (!rows.length) return null;
  const preferred = rows.find(x => x.viewport === preferredViewport) || rows[0];
  const ranked = [...rows].sort((a, b) => snapshotCompletenessScore(b) - snapshotCompletenessScore(a));
  const best = ranked[0];
  // Prefer the requested first viewport only when it is very close to the most complete DOM.
  // The tighter floor reduces the chance of exporting a desktop tree that omitted mobile-only
  // navigation/sections (or vice versa) while still avoiding pointless viewport churn.
  return snapshotCompletenessScore(preferred) >= snapshotCompletenessScore(best) * 0.965 ? preferred : best;
}
