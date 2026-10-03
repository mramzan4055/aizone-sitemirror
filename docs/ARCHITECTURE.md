# V5 architecture addendum — Figma Engine

V5 keeps the existing SiteMirror capture/runtime as the only web-truth layer. After rendered DOM capture it adds an isolated design compiler:

`Chromium rendered truth -> SMFIG v2 normalization/assets/design intelligence -> offline Figma Plugin API adapter -> Smart Re-import`

The compiler is failure-isolated from the frontend exporter. Figma artifacts use the same local asset store and verification data. Stable Figma `projectId` is inherited across Capture again revisions, while the capture job UUID remains unique. See [FIGMA_ENGINE_V5.md](FIGMA_ENGINE_V5.md) and the preserved master contract under `figma-master-v2/`.

---

# Architecture

SiteMirror 4 is one Next.js 16 application with an embedded capture engine and an Adaptive Fidelity capture path.

```
Browser ──HTTPS──▶ Next.js (Node.js, one process)
                    ├─ app/page.tsx ............ dashboard (React, client-side polling)
                    ├─ app/login ............... password sign-in (HMAC-signed cookie)
                    ├─ app/api/engine/[...] .... authenticated JSON API ─┐
                    ├─ app/preview/[...] ....... sandboxed preview of exports
                    └─ instrumentation.ts ...... starts the worker at boot │
                                                                          ▼
                    capture-service/src (engine, shared by both modes)
                    ├─ service.mjs ... API logic (validation, actions, files, diagnostics)
                    ├─ store.mjs ..... SQLite queue + projects (node:sqlite, WAL)
                    ├─ queue.mjs ..... worker loop, leases, heartbeat
                    ├─ engine.mjs .... discover → capture → localise → verify → package
                    ├─ assets.mjs .... HTML/CSS rewriting and asset localisation
                    ├─ security.mjs .. network policy, scope rules, pinned fetch
                    └─ browser.mjs ... finds/launches a working Chromium
                                         │
                                         ▼
                    DATA_DIR (default ~/sitemirror-data)
                    ├─ sitemirror.sqlite (+ WAL)
                    ├─ <project-id>/ export/ screenshots/ pages/ raw-assets/ frontend.zip
                    ├─ .chromium/ (extracted bundled browser + fonts.conf)
                    └─ fonts/ (optional extra fonts)
```

## Modes

| Mode | When | How |
| --- | --- | --- |
| **Embedded** (default) | `CAPTURE_API_URL` not set | Route handlers call `service.mjs` directly; the worker runs in the same process. Previews are served by `/preview/<id>/<token>/…`. |
| **Remote** | `CAPTURE_API_URL` + `CAPTURE_API_KEY` set | Route handlers proxy to `capture-service/src/server.mjs` on another machine (bearer auth). Previews come from that server's preview origin. |

## Request flow

1. The dashboard calls `/api/engine/<route>` (same origin, session cookie).
2. The route handler checks the session and, for POSTs, the Origin/Sec-Fetch-Site headers (works behind Hostinger's proxy).
3. Only allow-listed routes pass: `health`, `diagnostics`, `diagnostics/browser`, `projects`, `projects/<uuid>[/capture|cancel|retry|file|delete|rename]`.
4. `service.handle()` validates input, updates SQLite and returns JSON or a file descriptor that is streamed back.

## Job lifecycle

`queued → discovering → review → queued → capturing → downloading → rewriting → validating → building → ready | ready_with_warnings`
(or `failed` / `cancelled` at any point).

- The worker claims the oldest queued job with a random lease; every write is conditional on that lease.
- A heartbeat renews the lease every 5 s. A job whose heartbeat is older than 45 s is re-queued (crash/restart recovery).
- Every stage writes a checkpoint (pages, assets, issues). Retry keeps captured pages and downloaded assets.
- Cancel flips a flag the worker checks at least once per second; deleting a project also counts as cancel.

## Capture pipeline (`engine.mjs`)

1. **Resolve the address** — follows redirects through the validated fetcher and uses the final URL as the capture root (fixes `example.com → www.example.com`).
2. **Discover** — sitemap(s) plus link crawling within depth/page limits; robots.txt per RFC 9309; redirect duplicates are excluded.
3. **Capture** — per page and screen size: Chromium renders through the pinned safe fetcher, scrolls the complete document, resolves lazy media, waits for fonts and delayed/hydrated states, materialises common reveal states/open Shadow DOM, and records source text + structural metrics independently per viewport.
4. **Localise & rewrite** — stylesheets (`@import`, `url()`, `image-set()`), images/srcsets, fonts, SVG/icon references, direct video/audio/posters and eligible scripts are downloaded and rewritten. Adaptive Fidelity keeps recognised local UI libraries while removing framework hydration/application runtimes and trackers; Safe removes executable source code; Preserve is the explicit experimental option. Selected internal links target captured local pages; unselected same-site links stay explicit live-source links and are blocked from leaving the isolated in-app preview.
5. **Verify** — the export is served on a private loopback port and re-rendered at matching sizes. Text is compared source→export at the same viewport, pixel screenshots mask moving video/canvas regions, and structural checks independently validate media coverage, hero media and document height alongside overflow/broken links.
6. **Package** — technical reports/README are written as separate artifacts; the deployable frontend ZIP is streamed reference-by-reference and excludes those reports plus unused observed network assets.

Issues carry a severity: **error** (something could not be captured), **warning** (worth checking), **info** (expected behaviour such as disabled forms). Only errors and warnings make a job "Ready · review".

## Security model

- **Dashboard access:** `ADMIN_PASSWORD` sign-in, HMAC-SHA256 signed `HttpOnly` `SameSite=Lax` cookie (`__Host-` prefixed and `Secure` over HTTPS), login rate limit, CSRF check on every POST, strict security headers (CSP, frame-ancestors, nosniff, referrer policy).
- **Network policy:** only public HTTP(S) on ports 80/443; private, loopback, link-local, CGNAT, multicast and metadata ranges are blocked after DNS resolution; sockets are pinned to the validated IP (no DNS rebinding); every redirect hop is re-validated; Chromium never follows a redirect by itself; non-GET requests, WebSockets, service workers, popups, downloads and iframes are blocked during capture.
- **Captured content:** exported HTML is untrusted. The preview is served with `Content-Security-Policy: sandbox allow-scripts …`, giving it an opaque origin with no access to the dashboard's cookies or API, and `connect-src 'none'`/`form-action 'none'`.
- **Files:** artifact names are allow-listed; paths are resolved under the project folder only.

## Browser resolution and persistent supervisor (`browser.mjs`)

`CHROMIUM_EXECUTABLE_PATH` → Playwright-managed Chromium → system Chrome/Chromium → bundled `@sparticuz/chromium` (`/tmp` then persistent extraction in auto mode).
The bundled build now uses a noexec-aware auto strategy: persistent executable roots are probed first (`CHROMIUM_RUNTIME_DIR`, versioned `DATA_DIR`, home cache, project runtime), with `/tmp` only as the last fallback; failed executable roots are skipped and compatibility libraries are tried automatically. It gets a
`fonts.conf` that points at real font folders, and is retried with its own shared libraries if the host lacks them.
If a persisted bundled extraction fails after restart/update, SiteMirror performs one clean re-extraction automatically.

V5.1 moved Chromium ownership to **process scope**, not job scope. V5.2 added an active idle probe, V5.3 added page-level transient retries and source-first motion recovery, V5.4 added deployed-host candidate rotation, and V5.5 adds noexec-aware persistent runtime roots, versioned browser extraction and a keeper page. `instrumentation.ts` starts the browser supervisor with the embedded worker. `ensureBrowser()` serializes concurrent launch attempts and reuses the connected instance; capture jobs create isolated contexts and never close the shared browser. Playwright `disconnected` events trigger bounded backoff recovery, while the idle probe also catches a browser that still reports connected but cannot create/use a page. Browser-crash jobs are requeued up to three times by default from durable checkpoints. Embedded mode uses Playwright pipe transport rather than a fixed debugging port. The sandbox is used when the OS allows it (`CHROMIUM_SANDBOX=auto`).

A Hostinger Node-app restart creates a new Node process, so startup instrumentation starts a fresh supervised Chromium.
For strict OS-level daemon persistence across machine reboots use the remote capture service under PM2/systemd on a VPS.
See `docs/CHROMIUM_SUPERVISOR.md`.
