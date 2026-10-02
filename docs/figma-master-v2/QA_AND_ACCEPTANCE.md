# QA and Production Acceptance Gates

No gate may be marked passed without evidence from the actual implementation/runtime.

## Gate A — Protocol integrity

- deterministic stable IDs;
- deterministic `.smfig` bundle for identical logical input;
- schema/semantic validation rejects malformed inputs;
- duplicate capture IDs rejected;
- asset hashes/lengths verified;
- node/depth/byte budgets enforced;
- unknown future fields are handled according to version policy.

## Gate B — Capture fidelity

Fixture corpus must include:
- flex row/column/wrap;
- vertical wrap;
- Grid px/fr/HUG, gap, placement and spans;
- nested stacking contexts;
- fixed/sticky;
- gradients/multiple backgrounds;
- shadows/blurs;
- images with cover/contain/object-position and non-uniform `fill` case;
- inline SVG and masks/clip paths;
- variable fonts/rich mixed text/list/link/clamp;
- transforms;
- pseudo-elements;
- shadow DOM;
- same-origin and cross-origin iframe boundary;
- canvas/WebGL fallback;
- video fallback/native feature gate;
- responsive/theme/state captures.

Every unsupported item must produce a diagnostic/fallback classification.

## Gate C — Figma adapter

Run inside current Figma Desktop/Web plugin runtime:
- import small fixture;
- import large fixture;
- no network in Offline profile;
- fonts preflight and substitutions reported;
- Grid/Auto Layout geometry checked;
- generated Variables/styles/components valid;
- Slots/variants/property values work;
- links/reactions work for supported cases;
- Motion mappings work for supported cases;
- export generated frame to PNG and compare with browser reference.

## Gate D — Re-import safety

Mandatory cases from `REIMPORT_MERGE_PROTOCOL.md`, including conflict and designer-layer preservation. Importing the same revision twice must be idempotent.

## Gate E — Visual quality

Track separate metrics; do not hide everything behind one score:
- geometry mean/max edge delta;
- pixel/perceptual image delta;
- editable text character percentage;
- raster fallback visible-area percentage;
- font substitution count;
- native vector area percentage;
- warnings/errors by category.

Suggested initial Balanced thresholds for fixture acceptance (calibrate on corpus):
- max geometry edge drift for native layout: <= 1.5 px for ordinary elements, <= 2 px for text-bound boxes;
- zero silently missing visible elements;
- zero unreported font substitutions;
- raster fallback only for documented unsupported subtrees;
- no security policy violations.

Perceptual thresholds must be empirically calibrated; do not claim a universal SSIM/pixel percentage without a representative corpus.

## Gate F — Performance/resilience

Test at least:
- 10k nodes;
- 50k nodes;
- maximum supported screen count;
- large image set;
- cancellation mid-import;
- malformed bundle;
- missing/corrupt asset;
- plugin restart/retry;
- low-memory behavior.

Record wall-clock/memory on target machines rather than making a “within seconds” promise for all sites.

## Gate G — Security

- offline manifest verified;
- no third-party endpoints in built plugin;
- SVG malicious fixture suite;
- bundle fuzz tests;
- Live Link replay/bad MAC/wrong session/oversize tests;
- password/input redaction fixture;
- dependency/license scan.

## Gate H — Release documentation

Update SiteMirror:
- README;
- CHANGELOG;
- architecture;
- SMFIG schema/version notes;
- limitations;
- security model;
- QA evidence;
- migration notes.

## Current kit status

The starter-v2 Node tests can validate protocol utilities in this environment. **Actual Figma runtime acceptance remains NOT EXECUTED here** and must be completed in the SiteMirror implementation/release environment.
