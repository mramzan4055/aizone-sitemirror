# AiZone SiteMirror Enterprise

High-fidelity website capture for public frontends you own or are authorised to copy.
SiteMirror discovers pages, lets you review/select them, renders each page in Chromium,
localises frontend assets, rewrites navigation to clean local routes, verifies the result,
and packages an editable static frontend ZIP.

**Current version: 4.0.0.** V4 is the enterprise-fidelity upgrade built from the V3 field
report. It keeps V3's clean routing and safe preview model, then adds adaptive rendering,
large media support, per-viewport content verification, dynamic-media-aware visual QA,
request retries/cache reuse, and source-domain SEO neutralisation.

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

V4 still runs as one Node.js web app: dashboard, API, queue/worker and Chromium capture
engine share one process. Follow [docs/HOSTINGER.md](docs/HOSTINGER.md).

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
6. **Rewrite** — internal links point to clean local pages such as `about/index.html`; an
   unselected same-site link never silently opens the original live website.
7. **Verify** — source and export are compared at the **same viewport** for text, layout,
   hero/media coverage, document height, console/resource failures and pixel differences.
8. **Package** — ZIP + capture report + manifest + verification metadata.

## Capture modes

### Adaptive fidelity — recommended

Best default for modern Next.js/React/Vue/animation-heavy sites. It keeps first-party
bootstrap/rendering scripts where they can be localised, removes obvious tracking and
third-party executable scripts, blocks outbound APIs/forms, and keeps the captured pages
navigating as static local documents. It also waits for Framer Motion/GSAP/AOS-style delayed
hero states before serialising the DOM.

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
