# Changelog

## 5.1.0 — Persistent Chromium supervisor / Hostinger recovery

- replaced per-job Chromium launch/close with one process-wide warm browser reused across captures;
- pre-warms Chromium automatically when the embedded Next.js capture worker starts;
- added Playwright disconnect monitoring and bounded automatic browser relaunch;
- added automatic requeue/resume (up to two attempts) when a capture loses Chromium;
- changed browser diagnostics to probe an isolated context inside the warm browser instead of destroying it after each test;
- added clean self-healing re-extraction of persisted `DATA_DIR/.chromium` when the bundled executable becomes stale/corrupt;
- documented Playwright pipe transport so embedded mode has no fixed Chromium debugging-port conflict;
- added browser runtime status fields (connected/supervising/restarts/last error) and exposed warm/recovery state in System Status;
- added `CHROMIUM_KEEPALIVE`, health/prewarm/recovery timing environment controls with production-safe defaults;
- updated standalone worker/API shutdown handling to stop the browser supervisor cleanly;
- added dedicated persistent-browser regression tests; integrated dependency-light suite is now 27/27;
- updated Hostinger guidance: managed Web/Cloud uses the Hostinger-supervised Node process + SiteMirror browser supervisor, while strict OS-level 24/7 service management remains a VPS/PM2/systemd responsibility.

## 5.0.0 — First-party Figma Engine / SMFIG v2

- integrated supplied Figma Engine Master v2 into the real V4 capture codebase instead of creating a parallel crawler/application;
- added viewport/state design-truth capture with stable semantic IDs, flex/Grid/layout/paint/text/media/interaction/motion metadata;
- added deterministic SMFIG v2 binary + debug JSON + import report + re-import base artifacts;
- added local asset hydration, parsed SVG sanitization, verification-reference screenshots and video/canvas visual fallbacks;
- added CSS variable graph, inferred tokens, typography styles, repeated component candidates, observed subtree variants, slot candidates and responsive groups;
- added offline Figma importer with bounded acknowledged asset streaming, editable frames/text/vectors/images, Auto Layout/Grid, variables, text styles, components, variants, Slots and prototype navigation;
- added Smart Re-import lineage across Capture again revisions and two-baseline source/Figma conflict detection;
- added revision-aware generated Design System sections; same-revision import avoids duplicate masters and Replace removes managed Design System sections;
- added optional `FIGMA_PLUGIN_ID` injection so generated plugin ZIPs use the Figma-assigned ID when configured;
- added Figma settings to Advanced capture UI and Figma downloads to project Downloads;
- preserved V4 frontend ZIP/preview/capture verification as an independent compatibility path;
- master source pack and starter-v2 are versioned under `docs/figma-master-v2/`;
- added V5 protocol/integration QA suite and explicit open Figma-runtime/performance gates.
- hardened Smart Re-import so stable-ID nodes moved between parents are re-parented instead of duplicated, while source-deleted layers with designer edits are preserved and conflict-marked;
- added inferred Figma variable modes/per-mode values, exact CSS-variable aliases where type-safe, and screen-level explicit variable-mode application;
- added richer text fidelity: truncation/max-lines, wrap mode, paragraph indent, list options, text case/decoration and variable-font metadata/fallback reporting;
- added evidence-based editable TEXT component properties alongside Slots and observed-state variants;
- added bounded smallest-subtree raster fallbacks for unsupported filters/3D/iframe surfaces, with local asset references rather than duplicated data URIs;
- hardened offline asset ingestion with SHA-256 verification in plugin UI, asset ID/hash/MIME/budget validation in the sandbox, and conservative SVG refusal/fallback;
- removed control-plane hard dependencies on `ipaddr.js` and `mime-types` by adding first-party SSRF/CIDR and MIME helpers, so API/security diagnostics can boot even when the heavy browser dependency set is unavailable;
- added an executable first-party mock Figma runtime regression for Smart moved-node identity and source-delete/designer-edit conflicts;
- release evidence now records master starter 23/23, integrated V5 24/24, focused Figma 11/11 and mock-adapter 2/2 local tests; real Figma runtime/build/Chromium gates remain explicitly open where the environment cannot execute them.

## 4.0.0 — Enterprise fidelity upgrade

Built from the first V3 production-style field report.

### Capture engine
- Added Adaptive Fidelity mode and made it the default for Balanced/Detailed captures.
- Added configurable dynamic settle time for delayed/hydrated/animated page states.
- Added full-page lazy/reveal activation for AOS and Elementor-style hidden sections.
- Added video/audio preload/materialisation and larger guarded media downloads.
- Added HTTP Range forwarding for media playback; partial 206 responses are never exported as full media files.
- Added controlled retry for transient timeout/reset errors.
- Reuses already-downloaded assets across viewport passes.
- Added original-path runtime mirrors for first-party static assets such as `/_next/static/...` to improve framework chunk loading.
- Added safe-mode canvas/WebGL raster fallback for visible canvases.
- Materialises open Shadow DOM roots for web components that would otherwise serialize as empty hosts.
- Fixed lazy `<source>` handling so `<picture>` uses `srcset` while `<video>/<audio>` uses `src`; also materialises lazy video posters.

### Rewriter / export
- Added three script policies: Safe, Adaptive, Preserve.
- Adaptive keeps first-party/localisable rendering scripts and inline bootstrap while removing obvious tracking/third-party executable code.
- Local static page links are forced to document navigation when framework routers are present.
- Default SEO mode neutralises source-domain canonical/hreflang/JSON-LD/URL assertions until a destination domain is known.
- Social preview images are localised.
- CSP remains offline-first: outbound API requests and forms are blocked by default.

### Verification
- Fixed false mobile text warnings by capturing source text independently per viewport.
- Added per-viewport source/export structural metrics.
- Added hero-media, image/video/canvas coverage and document-height checks.
- Video/canvas pixels are masked from pixel diff and verified structurally instead.
- Script-mode notes are de-duplicated to a capture-level note.

### UI
- Balanced defaults to Adaptive Fidelity with desktop + mobile.
- Detailed adds tablet, longer dynamic settle, and larger recommended time/asset budgets.
- Added SEO metadata and dynamic-settle controls under Advanced settings.
- Compare/Visual Match copy now explains dynamic-media masking and structural verification.
- Added “Media & hero fidelity” issue grouping.

### Documentation / regression coverage
- README rewritten for V4 architecture and operating modes.
- Added `docs/V4_ENTERPRISE.md` with field-report root-cause analysis.
- Acceptance fixture now covers delayed hero settlement, responsive-only text and SEO neutralisation.

## 3.0.0 — Advanced merge

- Combined the stronger V2 Chromium/extraction engine with cleaner local linking/export behaviour.
- Added clean page routes, local placeholders for uncaptured pages, improved lazy loading, animation preservation and Hostinger deployment documentation.

See `docs/V3_UPGRADE.md` for the full V1/V2 → V3 history.
