# Changelog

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
