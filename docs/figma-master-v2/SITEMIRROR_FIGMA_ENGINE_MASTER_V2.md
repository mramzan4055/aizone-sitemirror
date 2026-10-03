# MASTER IMPLEMENTATION CONTRACT — SiteMirror Figma Engine Master v2

**Research snapshot:** 2026-10-02  
**Project:** SiteMirror  
**Status:** Architecture freeze for next implementation phase

> This document supersedes the v1 master handoff where the two conflict. v1 remains useful as a starter/reference, but v2 is the production target.

---

## 1. Product mission

SiteMirror must be able to take the same rendered website/project it already captures and produce a Figma Design document that is:

- visually faithful;
- natively editable where the Figma model can represent the web result;
- responsive/design-system aware rather than a pile of absolute screenshots;
- safe to update repeatedly without destroying a designer's manual changes;
- usable offline with no hosted conversion dependency;
- able to expose an optional local-only live update workflow;
- future-proof enough that the same neutral design truth can feed React, Next.js, Vue, design-token and experimental native `.fig` adapters later.

The engine is a **design reconstruction compiler**, not merely an HTML parser.

---

## 2. Non-negotiable system architecture

```text
                   EXISTING SITEMIRROR PROJECT
             Browser / clone / assets / page states
                            |
                            v
+-------------------------------------------------------------+
|  A. Capture Truth Runtime                                   |
|  DOM + layout + paint + text + assets + semantics + states |
|  interactions + motion + source provenance                 |
+-------------------------------------------------------------+
                            |
                            v
+-------------------------------------------------------------+
|  B. Normalization / Asset Hydration                         |
|  embed bytes, sanitize SVG, dedup, MIME sniff, screenshots |
|  stylesheet/token graph, stable identities, warnings       |
+-------------------------------------------------------------+
                            |
                            v
+-------------------------------------------------------------+
|  C. SMFIG v2 — SiteMirror Neutral Design Protocol          |
|  deterministic, versioned, Figma-independent               |
+-------------------------------------------------------------+
             |                              |
             v                              v
+-------------------------+     +-----------------------------+
| D. Design Intelligence  |     | Reference screenshots/QA    |
| layout inference        |     | geometry + perceptual diff  |
| tokens/styles           |     | fallback accounting         |
| components/slots        |     +-----------------------------+
| variants/interactions   |
| motion                  |
+-------------------------+
             |
             v
+-------------------------------------------------------------+
|  E. Figma Adapter                                           |
|  Official Plugin API: nodes, text, Grid, Auto Layout,      |
|  variables, styles, components, Slots, reactions, Motion   |
+-------------------------------------------------------------+
             |
     +-------+---------+
     |                 |
     v                 v
Offline import      Local Live Link (optional separate profile)
network = none      loopback only + pairing + revision protocol
     |                 |
     +-------+---------+
             v
+-------------------------------------------------------------+
| F. Re-import / Conflict-aware Update                        |
| stable IDs, base fingerprints, user-edit preservation       |
+-------------------------------------------------------------+

Optional later adapters from SMFIG v2:
- React / Next.js / Vue exporters
- design tokens
- experimental native `.fig`
- other design tools
```

### Core rule

**Never couple the SMFIG schema to Figma node typings.** The browser/web result is the source of truth. Figma is one target model.

---

## 3. Product modes

SiteMirror should expose three fidelity profiles. They change fallback policy, not the capture truth.

### Editable First
Prefer native text, vector, Auto Layout/Grid and components even if a small visual approximation is required. Every approximation is reported.

### Balanced — default
Use native Figma structures while geometry stays within tolerance. If a subtree cannot be reconstructed safely, use the smallest raster/vector fallback that preserves appearance.

### Pixel First
Prefer exact appearance. If native reconstruction, missing fonts or unsupported CSS exceed tolerance, rasterize only the smallest affected subtree and record why.

The user can separately choose design-intelligence levels:

- Components: Off / Suggested / Aggressive
- Tokens: Off / CSS variables only / CSS + inferred repeated values
- Interactions: Off / Links only / Safe inferred prototypes
- Motion: Off / Safe supported mappings

---

## 4. Export UX inside SiteMirror

Add `Export -> Figma` to each SiteMirror project.

### Capture selection
- selected pages / all pages;
- current route state / saved route states;
- Desktop, Laptop, Tablet, Mobile and custom widths;
- light/dark/other known themes;
- optional hover/focus/selected/disabled captures for component candidates;
- optional scroll-state capture for sticky/fixed elements.

### Export output
Primary:
- `.smfig` v2 first-party bundle for large exports;
- `.smfig.json` for debug/small exports.

The v2 `.smfig` bundle should be a deterministic first-party container, not a dependency on an arbitrary ZIP parser. See `docs/SMFIG_V2_SPEC.md`.

### Preflight
Before import show:
- screen count and dimensions;
- native/editable estimate;
- assets and total bytes;
- fonts exact/available/substituted;
- design token candidates;
- components/variants/slots candidates;
- unsupported/raster fallback count;
- interactions/motion candidates;
- warnings and plan-dependent features (for example video upload or enterprise-only variable extensions).

### Import completion report
Show actual, not estimated:
- created native nodes;
- editable text percentage;
- vector percentage;
- raster fallback area percentage;
- component/instance/slot counts;
- variables/styles created;
- exact and substituted fonts;
- geometry drift repairs/rollbacks;
- prototype links/reactions created;
- motion tracks/styles created;
- visual QA metrics;
- skipped/conflicted updates on re-import.

---

## 5. SMFIG v2 — mandatory protocol changes

v1 used sequential IDs and generic `style`/`layout` objects. That is insufficient for production update, design-system and motion workflows.

SMFIG v2 must include:

### Document identity
- `format: "SITEMIRROR_FIGMA"`
- `version: 2`
- `engineVersion`
- `projectId`
- `captureRevision`
- `createdAt`
- capture settings and browser/environment snapshot;
- optional source commit/build fingerprint.

### Stable screen identity
Each screen must have a deterministic ID based on project + route + viewport + theme + state set, not array order.

### Stable node identity
Every visual/source node needs:
- `captureId` — stable across equivalent re-captures;
- `sourceIdentity` — semantic path/source-map/framework hints;
- `contentHash` — current normalized content/style fingerprint;
- `structuralHash` — subtree shape independent of literal text/image content where useful;
- optional `sourceLocation` when SiteMirror's clone/AST pipeline can provide it.

Sequential `sm_1`, `sm_2` IDs are forbidden for production re-import.

### Typed web truth
Do not store every CSS field in one untyped object. Separate:
- geometry;
- stacking/paint order;
- layout web truth;
- sizing constraints;
- paints/background layers;
- borders/outlines;
- effects/filters;
- transforms;
- typography/runs;
- masks/clips;
- media;
- accessibility/semantics;
- states;
- interactions;
- motion;
- source token references;
- fallbacks and warnings.

### Design hints
Design intelligence is a separate namespace:
- inferred Figma layout candidate;
- sizing candidate;
- component candidate key;
- slot candidate;
- token/style bindings;
- confidence score + evidence;
- expected geometry after native reconstruction.

It must be possible to throw all design hints away and still recreate a visually faithful absolute design.

---

## 6. Capture runtime — production requirements

Run inside the same rendered browser context SiteMirror already uses. Never make the Figma plugin crawl the target website.

### 6.1 Deterministic capture preparation
Before capture:
1. wait for SiteMirror's network-idle strategy;
2. wait for `document.fonts.ready` with a timeout;
3. wait for relevant images/video posters;
4. record motion definitions **before** freezing animation;
5. pause CSS animation and transition playback for static geometry capture;
6. disable smooth scrolling/carets;
7. resolve lazy-loaded content according to SiteMirror's existing full-page strategy;
8. record browser zoom/device scale factors;
9. freeze deterministic date/random-dependent fixtures only when SiteMirror already supports it — do not silently mutate arbitrary page logic.

### 6.2 DOM and visual tree
Capture:
- open shadow roots;
- same-origin iframes recursively;
- closed shadow/cross-origin iframe bounding boxes and host screenshot fallback hooks;
- pseudo-elements including `::before`, `::after` and list markers when visible;
- form-control values/state;
- SVG including referenced/use content where resolvable;
- canvas/WebGL screenshot fallback;
- video poster/current safe frame plus optional original video asset if already captured by SiteMirror.

### 6.3 Stable identity
Preferred order:
1. source/AST identity already known by SiteMirror;
2. explicit stable `data-*` component/key IDs;
3. framework metadata available in the cloned build;
4. stable semantic DOM path (tag/role/stable id/class/nth-of-type only as last component);
5. deterministic collision suffix based on parent identity + sibling structural hash.

Do not include volatile CSS-module hashes or random runtime IDs when they can be recognized as generated.

### 6.4 Paint order / stacking contexts
DOM order alone is not enough. Capture enough data to rebuild effective paint order:
- positioned/z-index values;
- stacking-context boundaries;
- opacity/transform/filter/isolation triggers;
- pseudo-element order;
- negative z-index descendants;
- auto-layout overlap direction candidate.

Production importer must order siblings by captured visual stacking, not merely DOM traversal.

### 6.5 Text
Capture original Unicode plus browser geometry. Preserve:
- font family fallbacks;
- font weight/style;
- variable font axis settings where observable;
- size/line-height/letter-spacing;
- horizontal/vertical alignment;
- text-transform separately from raw characters;
- decoration type/color/offset/skip-ink where observable;
- paragraph spacing/indent;
- list type/level/marker content;
- links/hrefs per range;
- white-space behavior and truncation/clamp metadata;
- direction/bidi and writing mode;
- OpenType/font-feature settings when safely obtainable;
- range-level styled text, not only one style per DOM element.

Use text-node Ranges and line/fragment geometry. Never treat `innerHTML` as text.

### 6.6 Images/media
Capture:
- `<img>` `currentSrc`, intrinsic dimensions, srcset selection;
- CSS image/background layers;
- `object-fit` and `object-position`;
- repeat/size/position per layer;
- image rendering/filter metadata;
- video source/poster/current-time metadata if available;
- original asset bytes through SiteMirror's existing asset store.

Deduplicate bytes by SHA-256. The plugin should create images/videos from bytes, never hotlink production target URLs.

### 6.7 CSS variables and design tokens
Computed styles lose the dependency graph. Therefore capture both:
- resolved visual values;
- authored CSS custom-property references and declarations when accessible through SiteMirror's downloaded stylesheets/CSSOM.

Build a token graph that retains alias relationships such as:
`--button-bg -> --color-primary -> #...`

### 6.8 Interactive states
For high-confidence component candidates, optionally capture:
- default;
- hover;
- focus/focus-visible;
- active/pressed;
- disabled;
- selected/checked/expanded;
- theme/size/variant classes/data attributes.

SiteMirror browser automation should create these states; the Figma plugin should never invent them.

### 6.9 Motion metadata
Before freezing animations capture:
- transitions: properties, durations, delays, easing;
- animation names, durations, delays, iteration count, direction, fill mode, play state;
- accessible `@keyframes` declarations from downloaded/CSSOM stylesheets;
- relevant transform/opacity/color/effect keyframes;
- reduced-motion alternative if captured.

Unsupported motion remains metadata/annotation, not fabricated Motion.

---

## 7. Figma node mapping — fidelity first

### 7.1 Containers
Default to `FrameNode` for web boxes that own children because frames support clipping, fills, effects, Auto Layout/Grid and sizing. Use groups only when a frame would change semantics unnecessarily.

Use Sections to organize top-level groups when the user enables “Organize with sections.” Sections are organizational, not web-layout nodes.

### 7.2 Shapes
Create native rectangles, ellipses, lines, polygons/stars only when the source is confidently equivalent. Do not destroy useful hierarchy merely to reduce node count.

SVG icons/logos remain vector when possible. Complex SVG can remain a vector subtree created from sanitized SVG.

### 7.3 Layout
See `docs/FIGMA_CAPABILITY_MATRIX_2026-10-02.md`.

Production requirements:
- Flexbox -> Auto Layout when verified;
- CSS Grid -> native Figma Grid with actual track sizes, child anchors/spans and alignments;
- normal flow -> inferred vertical/horizontal Auto Layout only when measured geometry proves it;
- absolute/sticky/fixed -> absolute positioning with constraints/prototype scroll metadata where relevant;
- min/max web sizing -> Figma min/max sizing where applicable;
- fixed/hug/fill -> `layoutSizingHorizontal` / `layoutSizingVertical` rather than only raw width/height;
- wrapped flex alignment -> `counterAxisSpacing` / `counterAxisAlignContent` where representable;
- overlap -> negative spacing and `itemReverseZIndex` where safe, otherwise absolute;
- every semantic layout inference must pass geometry validation or roll back.

### 7.4 CSS Grid detail
v1 only set row/column counts and gaps. v2 must additionally map:
- fixed px tracks -> Figma `FIXED`;
- `fr` tracks -> Figma `FLEX` with fractional value;
- fit-content/content-like tracks -> `HUG` where valid;
- item row/column positions;
- row/column spans;
- item cell alignment;
- row auto creation when equivalent;
- manual placement when CSS placement is explicit;
- current constraints: unsupported subgrid/masonry/minmax semantics fall back after geometry validation.

### 7.5 Paints/backgrounds
Map all ordered representable layers:
- solid colors;
- linear/radial/conic -> Figma angular gradients;
- image fills including crop/fit/tile;
- multiple fills with opacity and blend mode;
- video paint when source bytes and Figma file plan permit it;
- simple repeating images with image `TILE` where equivalent;
- unsupported paint/filter combination -> smallest subtree fallback.

### 7.6 Images and `object-fit`
Figma image fills support `FILL`, `FIT`, `CROP`, `TILE` — **not `STRETCH`**. The v1 starter's `STRETCH` assumption for CSS `object-fit: fill` is invalid.

Policy:
- contain -> FIT;
- cover -> FILL/CROP with correct transform;
- none/positioned -> crop/transform or native-size wrapper;
- fill -> if source aspect ratio already matches target, normal image fill; otherwise use a pixel-faithful rasterized element or explicitly reported approximation according to fidelity mode.

### 7.7 Effects
Support native equivalents for:
- drop shadow;
- inner shadow;
- layer blur;
- simple backdrop blur -> background blur;
- CSS `drop-shadow()` where semantically compatible;
- opacity/blend modes.

Newer Figma effects (noise/texture/glass/shaders) are not goals merely because they exist. Use them only when there is a real source mapping or explicit SiteMirror authoring extension.

### 7.8 Masks and clip paths
Do not default every mask to raster.

Try in this order:
1. native clipping for rectangular overflow;
2. simple circle/ellipse/rounded/inset clip -> native geometry/mask;
3. SVG/path clip -> vector mask when safe;
4. alpha/luminance web mask -> Figma mask when equivalent;
5. raster fallback.

### 7.9 Transforms
Support translate/rotate/scale and 2D transform matrices where Figma can reproduce them. Use transform groups/vector strategy for advanced 2D cases only when geometry validates. 3D perspective/skew remains candidate for raster/vector flattening unless a proven native mapping exists.

---

## 8. Typography — full editable text target

The importer must build text with fonts loaded before modification.

### 8.1 Font resolver
Resolution order:
1. exact family/style/variation axes;
2. same family nearest static/variable instance;
3. project-configured fallback map;
4. safe default.

Always report substitution.

### 8.2 Variable fonts
Figma's current Plugin API supports variable-font `variationSettings`. Capture and apply supported axes rather than collapsing everything to named static weights.

### 8.3 Rich text
Support range-level:
- font name/axes;
- size;
- fill;
- text case;
- letter spacing;
- line height where applicable;
- decoration;
- hyperlink;
- list options/spacing/indentation;
- paragraph indent/spacing;
- text-wrap style where a web equivalent is confidently inferred.

### 8.4 Sizing/truncation
Map:
- natural inline text -> hug/auto resize;
- fixed-width paragraph -> height auto or fixed as captured;
- line clamp/ellipsis -> Figma truncation/max lines when equivalent;
- vertically centered text where source requires it.

Do not force every text node to `textAutoResize = NONE` as the v1 starter did.

---

## 9. Design tokens, variables and styles

### 9.1 Variable hierarchy
Prefer source-authored CSS variable graph over arbitrary clustering.

Suggested local collections:
- `SiteMirror / Primitives`
- `SiteMirror / Semantic`
- `SiteMirror / Component`
- `SiteMirror / Motion`

Do not require enterprise-only extended collections. If available, they can be an optional optimization.

### 9.2 Modes
Map captured modes such as:
- Light / Dark;
- Brand A / Brand B;
- density/size modes only when actually authored.

Set explicit variable mode on each imported screen/frame as appropriate.

### 9.3 Types/scopes
Use current Figma variable types/scopes:
- COLOR;
- FLOAT;
- STRING;
- BOOLEAN;
- EASING;
- TIMING.

Assign scopes such as fills, stroke, corner radius, width/height, gap, opacity, font size/weight/line-height, etc. so the generated design system is usable in Figma's picker.

### 9.4 Composed colors
When the web design separates base color and opacity tokens, preserve that relationship using Figma composed color variables when supported instead of flattening to RGBA.

### 9.5 Aliases
Preserve CSS custom-property aliases as Figma variable aliases where type-compatible.

### 9.6 Styles
Create local Text/Paint/Effect styles for meaningful repeated style bundles. Variables represent values/tokens; styles represent reusable bundles. Do not create thousands of one-off styles.

---

## 10. Components, properties, variants and Slots

Componentization is a **post-fidelity pass**.

### 10.1 Evidence sources
Highest confidence first:
1. SiteMirror/source AST component identity;
2. explicit `data-component`/stable framework metadata;
3. repeated structural fingerprint + style-slot similarity;
4. repeated semantic patterns.

### 10.2 Component properties
Use current Figma properties when evidence exists:
- TEXT — changing label/content;
- BOOLEAN — optional icon/badge/section visibility;
- INSTANCE_SWAP — interchangeable icon/avatar/subcomponent;
- VARIANT — captured size/state/theme variant;
- SLOT — freeform child region that varies across structurally equivalent component instances.

Figma Slots are especially valuable for card/list/container components where the shell repeats but interior content is not just a few text overrides.

### 10.3 Variant rules
Create variants only for states actually captured or clearly encoded in source (`size=sm`, `aria-pressed`, `disabled`, etc.). Never generate imaginary hover/disabled variants.

### 10.4 Override preservation
Instances must keep text/image/visibility/property overrides when replacing repeated copies with component instances. Componentization is rejected if the transformation creates unacceptable geometry drift or loses required content.

---

## 11. Interactions and prototype reconstruction

Website behavior is richer than Figma prototypes; only map safe, documented equivalents.

### Safe v2 targets
- text/link URL -> Figma hyperlink;
- links to another captured route -> prototype navigation to that screen when unambiguous;
- same-page anchor -> scroll target where Figma action supports the needed behavior;
- simple open/close overlays/dialogs when captured state pairs and trigger are known;
- basic component interactive state switching when real states were captured.

### Do not infer
- arbitrary JavaScript business logic;
- network/API actions;
- authentication flows;
- form submission behavior;
- timers/conditions with insufficient evidence.

Unsupported interactions are stored as metadata and can be exposed as Dev Mode annotations.

---

## 12. CSS Motion -> Figma Motion

Current Figma Plugin API can work with Motion timelines, animation styles and manual keyframe tracks. v2 should exploit this selectively.

### 12.1 Safe mapping
Start with:
- opacity;
- translation X/Y;
- rotation;
- scale;
- supported color/paint/effect properties;
- repeated common transitions that can become reusable animation styles.

### 12.2 Motion tokens
Map reusable CSS easing/duration variables to Figma EASING/TIMING variables.

### 12.3 Custom animation styles
When a repeated authored animation pattern is detected, optionally create a local custom Motion animation style rather than duplicating tracks.

### 12.4 Validation
Motion is never allowed to change the static captured first frame. If a CSS animation cannot be translated reliably, keep static design + motion metadata/warning.

---

## 13. Re-import / update is a production requirement

A one-shot importer is not enough for SiteMirror.

Each managed node stores compact plugin metadata:
- project ID;
- screen ID;
- capture ID;
- capture revision;
- imported base fingerprint;
- managed fields bitset/version;
- component/token identity if relevant.

### User modes
- **Smart Update (default):** update only properties still matching the previous imported base; preserve manual edits and show conflicts.
- **Strict Sync:** SiteMirror wins for managed fields.
- **Replace Screen:** rebuild selected screen; explicit destructive action.

See `docs/REIMPORT_MERGE_PROTOCOL.md`.

---

## 14. Optional Local Live Link

Default/community plugin stays offline.

For users who want real-time-like iteration, ship a separate profile/build that connects only to a SiteMirror process bound to `127.0.0.1`.

Properties:
- loopback only;
- no cloud relay;
- random pairing secret/session nonce;
- explicit user pairing;
- revisioned patches;
- authenticated messages;
- maximum payload/rate limits;
- origin/handshake validation;
- reconnect with full-snapshot fallback after revision gap;
- Smart Update merge rules still apply.

See `docs/REALTIME_LIVE_LINK.md`.

---

## 15. Visual QA and automatic repair

A serious importer needs evidence, not a subjective “looks close.”

### 15.1 Reference artifacts
For each captured screen/state:
- original browser screenshot;
- important subtree crops/rects;
- SMFIG v2;
- warning/fallback map.

### 15.2 Import validation
After building a subtree:
- compare expected vs actual node geometry;
- semantic layout that exceeds tolerance rolls back to absolute;
- detect missing assets/fonts;
- maintain editable/native/raster counters.

### 15.3 Pixel/perceptual validation
For full-screen or targeted subtree QA:
1. Figma `exportAsync()` imported frame to PNG;
2. compare against embedded reference in plugin UI/local QA harness;
3. produce diff heat map/metrics;
4. identify the worst region;
5. apply deterministic repair rule (layout rollback, font strategy, paint correction, or raster fallback according to fidelity mode);
6. re-check with bounded repair iterations.

Do not use a fake single “quality score” as proof. Keep separate metrics for pixel delta, geometry drift, text editability, raster area and substitutions.

---

## 16. Security contract

### Offline build
- `networkAccess.allowedDomains = ["none"]`;
- no fetch/WebSocket/SSE;
- no target credentials/cookies in SMFIG;
- no HTML/JS execution;
- no external resource fetch;
- untrusted SVG sanitized before import and revalidated defensively;
- MIME sniffing, not extension trust;
- per-asset and total-size caps;
- node/depth/string/run caps;
- malformed numeric values rejected;
- decompression/bundle bounds;
- path traversal impossible in the custom container.

### Live build
Same rules plus:
- only exact loopback endpoints in manifest;
- bridge binds `127.0.0.1`, never all interfaces;
- pairing secret;
- protocol version + revision;
- message authentication;
- payload/rate limits;
- no arbitrary URL proxy endpoint.

See `docs/SECURITY_THREAT_MODEL.md`.

---

## 17. Performance architecture

### Capture
- cap nodes per screen (default 20k, configurable up to tested limit);
- avoid serializing invisible non-design DOM;
- deduplicate repeated strings/tokens/assets;
- chunk asset hydration;
- capture screenshots with existing SiteMirror infrastructure.

### Figma import
- staged pipeline: preflight -> assets/fonts -> roots -> native build -> intelligence -> QA;
- chunk/yield between large groups;
- cache image/video handles and loaded-font promises;
- create variables/styles/components after native screen build unless needed earlier;
- disable expensive component inference at extreme node counts unless explicit;
- bounded visual-repair iterations.

### Large assets
Figma image limitations and video plan/size restrictions must be checked during preflight. Oversized images should be downsampled only according to explicit quality policy; preserve source asset metadata.

---

## 18. Product-quality layer organization

Default top-level organization:

```text
Section (optional): <route>
  Frame: <route> / Desktop / Light
  Frame: <route> / Tablet / Light
  Frame: <route> / Mobile / Light
```

Generated design-system area (optional separate page/section):
- Foundations / Variables
- Text styles
- Effects/styles
- Components
- Variants

Naming priority:
1. original component/source identity;
2. accessibility role + label;
3. stable semantic id/class;
4. semantic tag;
5. generic layer type.

Never expose hashed internal IDs as primary layer names.

---

## 19. Figma developer handoff metadata

Where useful, v2 may add:
- node descriptions;
- Dev Mode annotations for unsupported behaviors/accessibility/source hints;
- relaunch data so a selected SiteMirror-managed root can offer `Update from SiteMirror`;
- documentation links/dev resources only for user/project URLs intentionally included by SiteMirror, never secret/local capture URLs.

This is additive; it must not be required for core visual import.

---

## 20. Direct `.fig` adapter

OpenPencil demonstrates that a native `.fig` reader/writer is technically achievable. Keep this path **experimental and isolated**.

Rules:
- SMFIG v2 remains the source contract;
- `.fig` code lives in a separate adapter;
- no primary feature depends on it;
- golden fixtures across Figma versions;
- explicit “Experimental” UX;
- official plugin import remains fallback;
- any third-party source reuse requires intentional license/notice review.

---

## 21. V1 issues that must be fixed, not carried forward

1. sequential capture IDs (`sm_1`) are not re-import safe;
2. JSON schema is too permissive and underspecified;
3. `object-fit: fill` -> `STRETCH` is not a valid Figma ImagePaint scale mode;
4. Grid mapping only uses counts/gaps; no track sizes/placement/spans;
5. Auto Layout does not set HUG/FILL/FIXED, min/max sizing, absolute children or full wrapping semantics;
6. only solid backgrounds/borders are imported in starter;
7. background image references are captured but not rendered by starter;
8. gradients/effects/filter mappings are missing in starter;
9. text rich-run support is minimal and every text node is forced to fixed text sizing;
10. variable fonts are not applied;
11. lists, hyperlinks, paragraph controls, truncation are missing;
12. components/tokens/variables are docs-only, not starter implementation;
13. interactions/Motion are absent;
14. re-import conflicts are absent;
15. pseudo-element geometry is owner-sized approximation;
16. visual stacking is mostly DOM order;
17. plugin UI accepts full JSON into memory without a strong preflight streaming/bundle strategy;
18. SVG sanitization is regex-only in starter and is not sufficient as the production sanitizer;
19. per-asset limit is checked but aggregate bundle/memory pressure needs a stronger gate;
20. browser smoke test was not executable in the previous container environment, so it remains a real CI gate.

The detailed audit is in `docs/V1_CODE_AUDIT.md`.

---

## 22. Implementation order

### Phase 0 — integrate, do not fork the app
- inspect SiteMirror's current capture/project architecture;
- place engine modules in existing workspace;
- identify current page/asset/screenshot/state IDs;
- connect docs/CHANGELOG conventions.

### Phase 1 — SMFIG v2 + stable capture
- stable IDs;
- strong schema/validator;
- typed paints/text/layout/assets;
- deterministic bundle;
- source provenance;
- fixture captures.

**Gate:** same unchanged page captured twice produces stable screen/node identities and deterministic normalized output except declared timestamps/revisions.

### Phase 2 — production static Figma fidelity
- full paints/gradients/images/effects;
- rich text/variable fonts;
- SVG/masks;
- Flex/Grid/sizing/constraints;
- stacking order;
- raster fallback pipeline;
- preflight/report UI.

**Gate:** golden fixture suite passes visual and no-silent-omission thresholds.

### Phase 3 — variables/styles/components
- CSS token graph -> variables/modes/aliases/scopes;
- local styles;
- component detection;
- component properties + Slots;
- variants from real states.

**Gate:** design-system transformations preserve visual geometry and content.

### Phase 4 — re-import
- metadata/fingerprints;
- Smart/Strict/Replace modes;
- conflict report;
- component/variable migration handling.

**Gate:** manual designer edits survive Smart Update fixtures.

### Phase 5 — interactions + Motion
- links/prototypes;
- captured state transitions;
- supported CSS Motion mapping;
- timing/easing variables;
- custom animation styles.

### Phase 6 — Live Link
- separate manifest profile;
- loopback bridge/pairing;
- revisioned patches;
- disconnect/resync/conflict handling.

### Phase 7 — visual repair + scale hardening
- Figma export diff;
- bounded auto-repair;
- 1k/5k/10k/20k+ node stress;
- malformed/fuzz/security tests;
- release telemetry only if SiteMirror already has an opt-in local/privacy-respecting analytics policy; engine correctness must not depend on telemetry.

### Phase 8 — optional native `.fig`
Only after official plugin path is stable.

Detailed roadmap: `docs/IMPLEMENTATION_ROADMAP.md`.

---

## 23. Production definition of done

Do not call SiteMirror Figma Engine production-ready until all critical gates in `docs/QA_AND_ACCEPTANCE.md` pass, including:

- no hosted third-party conversion service;
- default importer is offline;
- stable deterministic IDs;
- safe re-import conflict handling;
- no silently missing visible elements;
- native rich text where supported;
- images/assets embedded;
- native SVG/vector when supported;
- modern Flex/Grid sizing and validation;
- exact warnings for fallbacks/substitutions;
- variables/styles/components/Slots produce usable design-system output;
- malformed/untrusted bundle cannot execute code or cause unbounded resource use;
- visual fixtures on actual Figma Desktop are recorded;
- performance tests at target scale;
- repository docs and changelog updated.

---

## 24. Engineering principle

**Fidelity is measured. Editability is counted. Intelligence is confidence-based. Updates are conflict-aware. Unsupported content is explicit.**

That principle should govern every tradeoff in this engine.

---

## 25. Completeness checklist

Before declaring a feature area “covered,” audit it against `docs/FULL_FEATURE_BACKLOG.md`. The backlog is deliberately broader than the phased roadmap: it exists to catch parity gaps that simple demo pages do not expose.

Current API assumptions and source links are pinned in `docs/FIGMA_CAPABILITY_MATRIX_2026-10-02.md` and `docs/RESEARCH_SOURCES.md`; re-check them at implementation/release time because Figma's Plugin API evolves regularly.
