# Changelog

## 5.5.0 — Hostinger noexec Chromium / persistent browser context lifecycle / Figma import repair

- Detects `EACCES`/`noexec` runtime roots with a real executable probe before Chromium extraction.
- Auto mode now prefers persistent executable roots (`CHROMIUM_RUNTIME_DIR`, `DATA_DIR`, home cache, project runtime) before `/tmp`.
- Repairs Chromium executable mode with `chmod 0755` and keeps a versioned bundled-browser cache to prevent stale extraction reuse across releases.
- Keeps one process-wide Chromium warm with a keeper page; successful capture jobs close only isolated contexts/tabs.
- Preserves active idle probes, candidate rotation and forced browser replacement on crashes; default job recovery remains three attempts.
- Uses native `next.config.mjs` and `next build --webpack` for Hostinger production compatibility.
- Keeps Playwright/Sparticuz external at runtime and traces bundled Chromium files into production builds.
- Figma output now states clearly that `.smfig` is not native `.fig`; adds `figma-import-guide.md`.
- Generated importer ZIPs contain a real `manifest.json` only when `FIGMA_PLUGIN_ID` is configured; otherwise they contain `manifest.template.json` + setup instructions.
- Source plugin manifest is now a template rather than a knowingly invalid install manifest.
- Added V5.5 Hostinger/Figma regression coverage and updated deployment diagnostics.

## 5.4.0 — Hostinger Chromium compatibility / candidate rotation / forced recovery

- Fixed the managed-hosting launch path that could report `browserType.launch: Target page, context or browser has been closed` even though the same project worked locally.
- Preserved the `@sparticuz/chromium` restricted-host process model (`--single-process`, `--no-zygote`, `--disable-setuid-sandbox`, headless-shell flags) instead of stripping the flags required on serverless-style hosts.
- Changed bundled-browser auto mode to try `/tmp/sitemirror-chromium` first, then `DATA_DIR/.chromium`, with one clean re-extraction per candidate.
- Added automatic retry with the compatibility libraries shipped in `al2023.tar.br` when the host's native runtime cannot load the bundled headless shell.
- Chromium launch now inherits the full managed Node environment.
- Added executable preflight diagnostics for loader, permission, zygote, sandbox, architecture and OOM-style failures.
- Added runtime candidate rotation after repeated unexpected disconnects.
- Browser-crash job recovery now force-restarts the browser instead of accepting a stale connected instance; default bounded recovery increased to three attempts and is configurable with `CHROMIUM_JOB_RECOVERY_ATTEMPTS`.
- Added `CHROMIUM_BUNDLED_MODE` and `CHROMIUM_TMP_DIR` controls and surfaced launch profile/extraction root in diagnostics.
- Preserved all V5.3 animation, responsive, export-cleanliness and Figma behaviors.
- Bumped root, capture service, engine report and Figma compiler version to 5.4.0.


## 5.3.0 — Resilient motion recovery / retries / split delivery

- Added source-first carousel recovery for common Swiper, Slick, Owl, Splide, Flickity and Bootstrap patterns: localized source behavior is preferred, with a local fallback only when controls/autoplay do not respond.
- Added hero autoplay, previous/next, pagination state, pointer/touch swipe and pause-on-hover/focus/hidden-tab fallback behavior.
- Added live-page dynamic annotations for slider library, active slide, autoplay interval, scroll reveal structures and hover/mega-menu relationships before framework runtimes are removed.
- Added AOS/Elementor scroll-reveal recovery using annotated states plus an `IntersectionObserver` fallback.
- Added source-first hover/mega-menu and Adaptive semantic-control recovery.
- Increased transient main-document/navigation recovery to three bounded attempts with backoff; persistent Chromium crash requeue remains separate.
- Improved responsive canonical-DOM scoring with navigation, buttons, forms, sliders and reveal structures and tightened equivalence tolerance.
- Split user deliverables: clean HTML/CSS `frontend.zip` and Figma-only `figma-package.zip`; individual protocol/debug artifacts remain technical downloads.
- Preserved recognised local UI initializers/CDN UI libraries in Adaptive mode while continuing to reject application/network/framework hydration code.
- Fixed missing-asset HTTP 404/410 classification containing a hidden control character.
- Added motion/recovery/export-split regression coverage. Local dependency-light evidence: integrated 40/40, focused Figma 12/12, mock Figma 2/2 and master protocol 23/23.
- Bumped root, capture service, engine report and Figma-managed version to 5.3.0.

## 5.2.0 — Fidelity recovery / clean frontend export / active idle health

- Fixed responsive capture regression by storing each viewport DOM and selecting the most complete rendered snapshot as the static export base instead of always using the first viewport.
- Added conservative readable HTML formatting so exported pages are no longer emitted as one giant line.
- Adaptive mode now removes Next/Nuxt/React/Vue hydration/application runtimes while preserving recognised local UI libraries; removed scripts are not downloaded.
- Frontend packaging is reference-driven and excludes capture reports, manifests, verification JSON, README/debug metadata and unused observed network assets.
- Source-side HTTP 404/410 assets are reported as informational notes rather than clone-failure warnings; visual verification still catches any resulting fidelity impact.
- Unselected same-site links stay explicit live-source links instead of creating local placeholder folders. The isolated in-app preview continues to block leaving the preview.
- Fixed real Figma compile failure caused by invalid stable-ID prefix `component-prop`; protocol-valid `component_prop` is now covered by a regression test.
- Downloads hide Figma artifacts when compilation fails and show the exact compiler error; technical files are separated from primary deliverables.
- Issues default to Errors + Warnings (`To review`); informational Notes remain available without being presented as failed capture items.
- Persistent Chromium supervisor adds an active idle health probe and automatically restarts a browser that is still `isConnected()` but cannot create/use a page.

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
