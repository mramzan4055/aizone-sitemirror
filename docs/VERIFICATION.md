# Verification

> The detailed results below are the retained full v2 runtime baseline from 2026-09-23. V4 changes have dependency-independent static verification in [QA_V4.md](QA_V4.md) and the field-report/root-cause audit in [V4_ENTERPRISE.md](V4_ENTERPRISE.md). Re-run the release-gate commands on Node 24 before production deployment; this document does not claim the V4 end-to-end Chromium suite ran in the current build container.

Executed on 2026-09-23 in a Linux build environment (Node.js 22.22, x64). The environment's
network only allows package registries, so real-world public sites could not be captured here;
all capture tests use the controlled fixture site in `capture-service/test/fixture`.

## Static checks

- `tsc --noEmit` — pass.
- `eslint .` — 0 errors, 0 warnings.
- `next build` — pass, 0 warnings (Turbopack). Also built with `output: "standalone"` exactly as Hostinger does.
- Clean install as a production host would do it: `NODE_ENV=production npm ci && npm run build` — pass (176 packages, ~25 s install, ~16 s build).

## Automated tests (`npm test`, 11 tests, all pass)

1. API authentication, private-target rejection, invalid URLs, page selection, cancel/retry, list summaries, preview token and sandbox headers, file allow-list, download filename, project deletion (row and files).
2. Checkpoints survive a process reload; cancellation updates the visible activity and blocks stale writes; retry keeps captured pages.
3. Expired worker leases are reclaimed; old workers cannot overwrite them.
4. Summaries are stored for the dashboard list; deleted projects count as cancelled for a running worker.
5. Private, reserved, metadata and IPv4-mapped IPv6 ranges are blocked.
6. Unsupported schemes, credentials, unsafe routes, file downloads and out-of-scope URLs are rejected.
7. Bare domains are accepted and normalised.
8. `www`/non-`www` and http/https are the same site; subdomains optional; different ports are different sites.
9. Include filters never block scanning of the start page.
10. Query variants map to distinct output paths; path traversal is refused.
11. Every redirect is revalidated; loops and size limits enforced.

## Capture acceptance (`npm run test:acceptance`) — pass

Real Chromium (the bundled `@sparticuz/chromium`, as on Hostinger) captures the fixture where
**the start URL 301-redirects to `www`** (the v1 failure):

- Capture root resolves to the `www` address; 3 pages captured; a redirecting duplicate (`/old-about`) is excluded.
- 9 assets localised (CSS `@import`, background SVG, local font, `srcset` and lazy images); 1 intentionally missing image reported.
- An image that redirects to `169.254.169.254` is blocked (network policy holds through redirects).
- 20 source/export comparisons across desktop 1440×900, tablet 768×1024 and mobile 390×844, including menu, accordion and tab states — **0% pixel difference**.
- Exported site works offline: mobile menu open/close, `<details>`, ARIA tabs, slider; form submission disabled (0 submissions reached the server); every internal link resolves; ZIP contents match the export.
- v1 engine against the same fixture: fails with "No pages could be captured".

## Browser end-to-end (production build, Playwright driving the real UI)

Sign-in (wrong and right password) → overview → new capture (address carried from the overview,
tablet toggled, permission) → discovery → review pages (excluded duplicate shown with reason) →
capture 3 pages → live progress → ready → preview (desktop and mobile frames, captured CSS applied) →
compare (side by side, difference) → issues → assets → ZIP download (valid, 400 KB) → projects,
activity, system status with browser test, guide, sample capture (with live preview) → dark mode
(system and toggled, persisted across reload) → mobile layout (no horizontal overflow, drawer navigation) →
single-page capture → cancel → capture again (finished as **Ready** with no warnings) → delete with
confirmation → rename → Escape inside a menu keeps the project open → sign out → API returns 401.

Server-level checks: unauthenticated page → redirect to `/login`; unauthenticated API → 401;
cross-origin sign-in → 403; POST without Origin → 403; private target → 400; security headers present
(CSP, X-Frame-Options, nosniff, Referrer-Policy).

## Standalone (Hostinger-style) run

The `.next/standalone` output was copied to an isolated folder with no `node_modules` above it and
started with `node server.js`. The worker started in-process, **Test browser** extracted and launched
the bundled Chromium from the traced files (2.1 s), a 3-page capture at three screen sizes finished,
the ZIP downloaded and the sandboxed preview was served. Peak memory for that capture (Node + Chromium):
about 430 MB.

## Not verified here

- A live Hostinger account (no access from this environment). The build and runtime were reproduced
  locally the way Hostinger runs Next.js (npm, standalone output, `PORT`, reverse-proxy headers).
- Captures of real third-party sites (network restricted). Real sites are heavier; plan for 500–900 MB
  during a capture and use a VPS if the hosting plan kills Chromium.
- The bundled-libraries fallback for hosts missing NSS libraries (the host here already had them).
