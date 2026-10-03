# AiZone SiteMirror V5.5 — Hostinger Noexec Chromium + Persistent Browser + Usable Figma Import

SiteMirror captures public frontends you own or are authorised to copy, produces a verified local frontend, and compiles the same rendered browser truth into the first-party **SMFIG v2** design protocol for editable Figma reconstruction.

**Current version: 5.5.0.** V5.5 is focused on the deployed Hostinger failure that reports `spawnSync ... EACCES`, while preserving the V5.3/V5.4 capture, motion, recovery and Figma engines.

## V5.5 Hostinger execution-root recovery

The V5.4 error proved that Chromium extraction could succeed while the selected filesystem still refused execution. V5.5 changes the launcher rather than retrying the same dead path:

- **Noexec-aware launch:** before inflating Chromium, SiteMirror creates and executes a tiny probe inside each candidate runtime root. `EACCES`/`noexec` roots are skipped instead of being retried.
- **Persistent executable roots first:** auto mode tries `CHROMIUM_RUNTIME_DIR`, `DATA_DIR/.chromium/<version>`, the user's home cache and a project runtime folder before `/tmp`. This directly handles Hostinger environments where `/tmp` is writable but not executable.
- **Permission self-repair:** the extracted Chromium binary is `chmod 0755` before the executable preflight.
- **Versioned browser cache:** bundled Chromium lives under a package-version cache key so a stale binary from an older release is never silently reused after redeploy.
- **One warm browser, disposable capture contexts:** the Node process owns one Chromium child. A keeper page keeps it warm; captures create/close isolated contexts/tabs and do **not** close the browser on success.
- **Automatic replacement only on failure:** idle probes recycle a wedged browser; disconnects use bounded backoff; capture crashes force a fresh browser and requeue the durable job up to three times by default.
- **Hostinger build compatibility retained:** `next.config.mjs` is native ESM and production builds use `next build --webpack`, avoiding TypeScript-config compilation and Turbopack/native-SWC startup paths on older managed Linux images.
- **Server runtime packages stay external:** Playwright and `@sparticuz/chromium` remain runtime dependencies and Chromium package files are explicitly included in Next.js output tracing.

See `docs/V5_5_HOSTINGER_NOEXEC_FIGMA.md`, `docs/CHROMIUM_SUPERVISOR.md` and `docs/HOSTINGER.md`.

## V5.5 Figma import flow

`design.smfig` is a SiteMirror design bundle, **not** Figma's proprietary `.fig` format. V5.5 stops presenting it as a direct Figma upload and ships an explicit local-plugin workflow:

- `figma-package.zip` — design bundle + importer + report + exact import guide.
- `figma-import-guide.md` — generated instructions matching whether the server has a valid Figma plugin ID.
- `figma-plugin-offline.zip` — contains a ready `manifest.json` only when `FIGMA_PLUGIN_ID` is configured.
- Without `FIGMA_PLUGIN_ID`, the package contains `manifest.template.json` + `SETUP_REQUIRED.txt`; an invalid placeholder manifest is no longer shipped as if it were installable.
- The checked-in source also uses `manifest.template.json`, preventing accidental import of a knowingly invalid manifest.
- Once the Figma-assigned ID is stored in Hostinger, every future capture produces a ready offline importer automatically.

The importer remains offline (`networkAccess.allowedDomains = ["none"]`) and reconstructs editable frames/text/vectors/images, layout, variables, components, variants, safe interactions and Smart Re-import metadata through Figma's Plugin API.

## V5.3 resilient motion + self-recovery

V5.3 targets the failure modes seen on animated marketing sites while keeping the exported frontend readable and editable:

- **Source-first motion recovery:** common Swiper/Slick/Owl/Splide/Flickity/Bootstrap carousel behavior is preserved when the localized source UI code remains healthy; if it fails after export, a local runtime takes over instead of leaving a frozen hero.
- **Hero autoplay + swipe fallback:** detected single-hero sliders keep active-slide state, autoplay hints, prev/next controls, pagination state, touch/pointer swipe and pause-on-hover/focus/hidden-tab behavior.
- **Scroll/reveal recovery:** AOS and Elementor reveal states are annotated during live capture and re-armed with `IntersectionObserver` in the static export when the source animation runtime is unavailable.
- **Hover/mega-menu recovery:** source hover behavior gets first chance; marked menus receive a local accessible hover/touch fallback only when the source behavior does not respond.
- **Transient self-retry:** navigation/main-document transient failures get up to three bounded attempts with backoff, in addition to the existing persistent-Chromium crash requeue path.
- **Richer responsive canonical DOM:** snapshot completeness now also considers navigation, buttons, forms, sliders and reveal structures, reducing the chance that an incomplete desktop/mobile render becomes the exported base.
- **Separate deliverables:** `frontend.zip` is the clean HTML/CSS website package; `figma-package.zip` is a separate Figma folder containing the SMFIG design, offline plugin, re-import baseline and import report.
- **Adaptive runtime safety:** recognised localized UI initializers may survive Adaptive mode, while application/network/framework hydration code remains filtered to avoid re-hydration corruption.

These fallbacks are intentionally pattern-based: they improve common real-world animated sites but do not claim perfect recovery for arbitrary proprietary WebGL/canvas/application logic. See `docs/V5_3_MOTION_RECOVERY.md`.

## V5.2 fidelity recovery

V5.2 fixes the regressions found on a real NETSOL single-page capture:

- **Responsive DOM recovery:** every requested viewport stores its own rendered HTML; the export chooses the most complete rendered snapshot instead of always reusing the first viewport. This prevents tablet/mobile sections from disappearing when a responsive site materialises different content per viewport.
- **Static-first adaptive mode:** recognised UI libraries can remain local, but Next/Nuxt/React/Vue hydration/application runtimes are removed from the static snapshot so a missing framework chunk cannot re-hydrate and corrupt the rendered DOM.
- **Readable HTML:** generated pages are formatted into a human-readable multi-line structure instead of being emitted as one giant line.
- **Clean frontend ZIP:** packaging is reference-driven. Reports/debug metadata and unused browser-observed assets are excluded from `frontend.zip`; technical reports remain separate downloads.
- **Figma compiler repair:** stable-ID prefixes are now protocol-valid and failed Figma builds no longer expose dead download buttons.
- **Long-idle Chromium probe:** the supervisor now performs an active page/context health probe while idle, so a connected-but-wedged Chromium is restarted automatically.
- **Issue clarity:** the Issues tab opens on Errors + Warnings; informational Notes remain available but are not presented as failures.

## V5.1 persistent Chromium runtime

V5.1 fixes the Hostinger idle/reopen failure mode by changing Chromium from a per-job disposable
process to a **process-wide warm browser supervised by the backend**. The Node server pre-warms
Chromium on startup, captures reuse isolated contexts, unexpected disconnects relaunch with
bounded backoff, and browser-crash jobs auto-requeue with bounded recovery from durable checkpoints.
Bundled Chromium can also self-heal a stale extraction by rebuilding `DATA_DIR/.chromium` once.
Embedded mode uses Playwright pipe transport, so it does not depend on a fixed debugging port.

Closing a user's browser tab or local computer session has no effect on the backend browser. If
Hostinger restarts the Node app, startup instrumentation automatically starts the supervisor and
pre-warms Chromium again. Hostinger Web/Cloud still cannot offer the same OS-level daemon control
as a VPS; for a strict service-manager guarantee use the remote capture service on a VPS with
PM2/systemd. See `docs/CHROMIUM_SUPERVISOR.md` and `docs/HOSTINGER.md`.

## V5 Figma flow

`Existing SiteMirror capture -> rendered design truth -> SMFIG v2 -> design intelligence -> offline Figma adapter -> Smart Re-import`

For every completed selected capture V5 can produce:

- `design.smfig` — deterministic first-party binary bundle with local assets.
- `design.smfig.json` — readable SMFIG v2 debug representation.
- `figma-plugin-offline.zip` — local Figma importer with **no network access**.
- `figma-reimport-base.json` — capture-side base snapshot metadata.
- `figma-import-report.json` — preflight, fidelity, diagnostics and open runtime gates.
- `figma-package.zip` — one Figma-only package containing the design, offline plugin, re-import baseline and report.
- a clean deployable `frontend.zip`; capture report, manifest and verification artifacts are separate technical downloads.

### One-time Figma plugin registration

Figma assigns plugin IDs; SiteMirror never fabricates one. Register/import the offline plugin
once in Figma, then set the assigned value as `FIGMA_PLUGIN_ID` in the SiteMirror environment
(Hostinger hPanel environment variables in production). Generated `figma-plugin-offline.zip`
packages will then receive that ID automatically. Without it, the ZIP contains `manifest.template.json` plus `SETUP_REQUIRED.txt`; it does not pretend an invalid placeholder manifest is installable.

### Implemented Figma reconstruction

- editable frames, text, SVG/vector nodes and localized image fills;
- Auto Layout, wrapping, padding, gaps, min/max sizing and native Grid track hints;
- Grid child row/column positioning and spans when representable;
- responsive desktop/tablet/mobile screens as separate Figma screen frames;
- rich text runs, hyperlinks, font fallback and variable-font settings where supported;
- CSS custom properties -> Figma variable collections with inferred responsive/theme modes, per-mode values and safe variable-alias reconstruction where exact references are known;
- repeated-structure component candidates, Figma component masters, observed-state variant sets, evidence-based Slot properties and inferred editable TEXT component properties;
- safe internal prototype navigation via Figma reactions;
- motion metadata preserved conservatively; unsupported website animation is never silently claimed as an exact Figma Motion mapping;
- bounded smallest-subtree raster fallback for unsupported filters/3D/iframe surfaces plus localized video/canvas poster/current-frame fallbacks, so fidelity-critical regions do not silently import blank;
- source verification screenshots bundled as Figma QA reference assets;
- stable project/screen/node capture IDs and revision lineage for re-capture;
- Smart Update with separate **source baseline** and **Figma baseline**; source-only changes update, designer-only edits are preserved, moved stable-ID layers are re-parented instead of duplicated, and source-deleted designer-edited layers are preserved as explicit conflicts;
- Strict Sync, New Import and Replace Project modes;
- parsed server-side SVG sanitizer plus conservative importer-side SVG refusal/fallback for scripts, event handlers, foreign/executable/embed content and unsafe external references;
- SMFIG/node/asset byte limits, content-addressed asset IDs, SHA-256 verification before plugin streaming, safe MIME enforcement, no `ImagePaint STRETCH`, and offline plugin CSP (`allowedDomains: ["none"]`).

### Capture UI

Advanced settings now expose Figma fidelity (`Balanced`, `Editable first`, `Pixel first`), component inference, token/variable inference, safe prototype links and motion metadata. Defaults remain intentionally simple: **Balanced + Suggested components + CSS/inferred tokens + Safe interactions/motion**.

## Important release status

The protocol/compiler/static integration is tested in this repository, but **actual Figma Desktop/Web runtime acceptance is still a release gate** in this build environment. Do not label a release fully production-certified until the offline plugin has been exercised in current Figma on the golden corpus, PNG/export fidelity compared, Smart Re-import conflict cases checked, and large-document gates completed. See `docs/QA_V5.md`.

The master architecture supplied for this phase is preserved under `docs/figma-master-v2/`, including the original starter-v2 source and QA contract. That pack remains the architectural source of truth for future Figma phases.

## Quick start

```bash
npm ci
cp .env.example .env.local
npm run dev
```

Requirements: **Node.js 22.17+**; Node 24 recommended. Before real captures run `npm run doctor`.

Figma-specific protocol tests:

```bash
npm run test:figma
```

Current V5.5 dependency-light release evidence includes **44/44 integrated tests**, **14/14 focused Figma/mock tests**, and **23/23 master protocol tests**, plus static manifest/network checks and a local persistent-browser lifecycle smoke. V5.5 adds regression coverage for noexec/EACCES runtime roots, versioned bundled-browser caches, keeper-page lifecycle, Hostinger webpack/native-ESM config and Figma manifest-template packaging while retaining the earlier fidelity gates. These do not replace the open real-Figma/runtime acceptance gates documented in `docs/QA_V5.md`; V5.5 evidence is in `docs/QA_V5_5_RELEASE_RESULTS.txt`.

For the complete V5 design, implementation map and open gates, read:

- `docs/FIGMA_ENGINE_V5.md`
- `docs/QA_V5.md`
- `docs/SECURITY_FIGMA.md`
- `docs/figma-master-v2/SITEMIRROR_FIGMA_ENGINE_MASTER_V2.md`

---

## V4 capture/runtime documentation retained below
High-fidelity website capture for public frontends you own or are authorised to copy.
SiteMirror discovers pages, lets you review/select them, renders each page in Chromium,
localises frontend assets, rewrites navigation to clean local routes, verifies the result,
and packages an editable static frontend ZIP.

## Quick start

```bash
npm ci
cp .env.example .env.local      # set ADMIN_PASSWORD
npm run dev                     # http://localhost:3000
```

Production: `npm run build && npm start`. Before a real capture, run `npm run doctor`.

Requirements: **Node.js 22.17+**; Node 24 is recommended. Use persistent storage for
`DATA_DIR` so projects survive deployments/restarts.

## Hostinger

V5.3 runs as one server-side Node.js web app: dashboard, API and queue/worker share the Hostinger-managed Node runtime, while one warm Chromium child is kept alive and supervised for reuse. Follow [docs/HOSTINGER.md](docs/HOSTINGER.md).

For a roughly 3 GB RAM managed plan, start with one capture job at a time, Balanced or
Detailed quality, and a 150–250 MB asset budget. Large sites should be split into selected
page batches instead of capturing hundreds of pages at once.

## Capture flow

1. **Discover** — sitemap(s), robots rules, redirects and rendered internal links are checked.
2. **Review** — search/select the pages that should be included.
3. **Render** — real Chromium loads each requested viewport, resolves lazy content, scroll
   triggers, fonts, responsive images, videos and delayed JS animation states.
4. **Capture** — the rendered DOM plus viewport-specific text/structure signatures are stored.
5. **Localise** — CSS, images, fonts, SVG references, video/audio and eligible scripts are
   downloaded and references are rewritten.
6. **Rewrite** — selected internal links point to clean local pages such as `about/index.html`; an
   unselected same-site link remains an explicit live-source link and is blocked from leaving the in-app preview.
7. **Verify** — source and export are compared at the **same viewport** for text, layout,
   hero/media coverage, document height, console/resource failures and pixel differences.
8. **Package** — a clean deployable frontend ZIP is built separately from capture/manifest/verification reports.

## Capture modes

### Adaptive fidelity — recommended

Best default for modern Next.js/React/Vue/animation-heavy sites. It serialises the rendered DOM,
keeps only recognised local UI-library scripts when useful, removes framework hydration/application
runtimes plus tracking/third-party executable scripts, blocks outbound APIs/forms, and preserves
static local navigation. It also waits for delayed hero/content states before serialising the DOM.

### Safe static snapshot

Removes executable source scripts and relies on the fully rendered DOM/CSS plus SiteMirror's
local fallbacks for common menus, ARIA tabs/collapses, Bootstrap/Elementor controls and
popular slider previous/next controls. Use this when maximum isolation matters more than
complex JavaScript behaviour.

### Preserve scripts — experimental

Keeps more non-tracking executable scripts. Useful for difficult components, but modern app
routers and API-backed widgets can still depend on original server endpoints. The exported
CSP continues to block outbound API/form activity until a developer intentionally reconnects it.

## V4 fidelity improvements

- **Per-viewport truth:** mobile export is compared with mobile source text, not desktop text.
- **Dynamic settling:** configurable 250–4000 ms post-scroll settle period for delayed heroes,
  hydration and JS animation libraries.
- **Lazy/reveal handling:** full-page scroll, eager image resolution, common lazy attributes,
  AOS and Elementor reveal-state materialisation.
- **Media:** video/audio/source/poster references are localised; larger hero media can be
  downloaded (up to a guarded per-resource ceiling and the project asset budget). Lazy
  `<source>` is context-aware: `<picture>` uses `srcset`, while `<video>/<audio>` uses `src`.
- **Component surfaces:** open Shadow DOM is materialised and Safe mode can rasterise visible
  canvas/WebGL surfaces instead of leaving blank regions. Remote iframe embeds remain explicitly
  reported because an offline clone cannot safely reproduce their live third-party service.
- **Request resilience:** transient first-party asset timeouts/resets receive a controlled retry.
- **Cross-viewport cache:** already-downloaded bundles/fonts/images are reused for later
  viewport passes rather than repeatedly fetched.
- **Visual QA:** moving video/canvas pixels are masked in raw pixel comparison while their
  element count, hero coverage and page structure are checked separately.
- **Structural QA:** warns when video/canvas/image coverage drops, hero media disappears, or
  the exported document becomes materially shorter than the rendered source.
- **SEO hygiene:** default export removes source-domain canonical/hreflang/JSON-LD/URL
  assertions when the destination domain is unknown, while keeping titles/descriptions and
  localising social preview images. Advanced settings can preserve original SEO metadata.
- **Cleaner reporting:** script-mode behaviour is reported once per capture instead of once
  per page; expected informational notes are separated from real warnings.

See [docs/V4_ENTERPRISE.md](docs/V4_ENTERPRISE.md) for the field-report audit and exact fixes.

## Verification philosophy

A successful HTTP request is **not** treated as proof of a correct clone. V4 checks multiple
independent signals:

- same-viewport text coverage;
- responsive horizontal overflow;
- image/video/canvas/SVG and hero-media structure;
- source/export document-height ratio;
- console and local HTTP failures;
- local-link integrity;
- pixel comparison with dynamic video/canvas regions masked;
- selected interaction states captured during source and replayed in the export.

The report remains diagnostic: application backends, login, checkout, search, remote APIs,
protected video streams and some framework-specific runtime behaviour can require manual work.

## Project layout

```text
app/                     Next.js dashboard/login/API/preview routes
components/app/          Capture workspace and project UI
components/ui/           Reusable UI primitives
lib/                     Client API/types, hooks, server auth
capture-service/src/     Browser, security, queue, asset rewriter and capture engine
capture-service/test/    Security/API/lifecycle/Chromium acceptance tests
docs/                    Architecture, deployment, audit and upgrade notes
```

## Tests

```bash
npm test
npm run test:acceptance
npm run typecheck
npm run lint
```

`test:acceptance` uses a controlled multi-page fixture with a real browser and validates
redirect handling, crawl restrictions, lazy assets, local links, interactions, forms, ZIP
contents and desktop/tablet/mobile comparisons.

## Documentation

- [V4_ENTERPRISE.md](docs/V4_ENTERPRISE.md) — V3 field-report findings and V4 changes
- [ARCHITECTURE.md](docs/ARCHITECTURE.md) — capture pipeline and security boundaries
- [HOSTINGER.md](docs/HOSTINGER.md) — managed Node.js deployment
- [DEPLOYMENT.md](docs/DEPLOYMENT.md) — VPS/PM2/remote service/Docker options
- [VERIFICATION.md](docs/VERIFICATION.md) — QA model
- [LIMITATIONS.md](docs/LIMITATIONS.md) — what still needs manual/backend work
- [V3_UPGRADE.md](docs/V3_UPGRADE.md) — previous V1/V2 → V3 merge history

Capture only websites you own or have explicit permission to copy. SiteMirror captures public
frontend presentation; it does not copy databases, private APIs, server code or authenticated data.
