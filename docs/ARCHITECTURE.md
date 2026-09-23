# Architecture

## Components

| Component | Responsibility | Runtime |
| --- | --- | --- |
| app/page.tsx + lib/sitemirror.ts | Projects, capture configuration, selection, progress, preview, comparisons and downloads | React/TypeScript |
| app/api/engine/[...path]/route.ts | Allowlisted API proxy, same-origin mutation check, upstream secret, streaming artifacts | Cloudflare Worker through Vinext |
| capture-service/src/server.mjs | Bearer-protected project API and separate-origin capability preview | Node 24 |
| capture-service/src/store.mjs | SQLite migrations, atomic claims, leases, cancellation and JSON checkpoints | Node built-in SQLite |
| capture-service/src/worker.mjs | Poller, heartbeat, recovery, bounded job execution | Independent long-lived Node process |
| capture-service/src/engine.mjs | Discovery, Playwright capture, safe interaction exploration, comparison and ZIP | Playwright Chromium |
| capture-service/src/assets.mjs | HTML/CSS parsing and resource localisation | Cheerio, PostCSS, srcset parser |
| capture-service/src/security.mjs | Scope, public-network validation, pinned HTTP transport and redirect checks | Node HTTP/TLS/DNS |
| capture-service/src/paths.mjs | Shared output mapping, relative links and traversal prevention | Pure functions |

The engine is independent of the dashboard. `runJob(job, {dir, checkpoint, isCancelled, validate})` is the connector boundary. A future WordPress connector can create jobs through the same API and consume reports without changing capture internals.

## State lifecycle

queued → discovering → review → queued → capturing → downloading → rewriting → validating → building → ready / ready_with_warnings.

Quick capture passes from discovery to capture without manual selection. Job status and stage are separate. A captured page is not automatically visually verified. `comparisons` records page, viewport and interaction state individually.

Jobs may also become failed or cancelled. Retry retains successful page/asset checkpoints. A 45-second expiring lease guards worker writes; a stale worker cannot overwrite a job reclaimed by another worker. The API and worker heartbeat are reported separately.

The first SQLite migration is applied idempotently on startup and recorded in schema_migrations. JSON checkpoint fields hold page, asset and issue records; indexes support queue claims. WAL and busy timeout permit API/worker coexistence.

## Capture and script policy

All normal browser HTTP(S) resources are fulfilled through the Node request boundary: public DNS validation, pinned socket lookup, redirect revalidation, bounded body and timeout. Source cookie jars, app credentials, service workers, WebSockets and non-GET actions are not forwarded. Source request capture removes response cookies. Robots exclusions apply to page discovery/navigation. HTML/CSS dependencies and responsive alternatives are collected and localised with parsers.

Safe mode keeps rendered DOM, styles and assets, removes executable source scripts and inline event handlers, and installs small local replacements for semantic ARIA toggles/tabs, native details and explicitly supported sliders. Source scripts downloaded during capture remain in assets for manual use. Optional external-script preservation retains downloaded script tags, while reporting that inline bootstraps and dynamic modules may need manual reconstruction. No generic hydration correctness is claimed.

Verification serves the actual export over local HTTP and blocks external requests. The same browser, scale, viewport, readiness process and known interaction selectors produce PNG pairs and pixel diffs. Per-viewport overflow, text and console observations accompany each pair.

## Storage boundary

Artifact paths are resolved beneath a per-project directory; Node filesystem calls are concentrated in the engine/assets and serving layer. The first release uses a local persistent volume. An object-storage backend would require a new filesystem/artifact adapter; it is not already implemented. The database and artifacts must be backed up consistently.

## API

All capture API calls require `Authorization: Bearer <CAPTURE_API_KEY>`.

| Method | Path | Behavior |
| --- | --- | --- |
| GET | /api/health | API and worker status |
| GET / POST | /api/projects | List projects / create discovery job |
| GET | /api/projects/:id | Durable state and results |
| POST | /api/projects/:id/capture | Start capture of selected `pages` URLs from review state |
| POST | /api/projects/:id/cancel | Cancel queued/running/review job |
| POST | /api/projects/:id/retry | Requeue failed/cancelled/warning job from checkpoints |
| GET | /api/projects/:id/file?name=... | Allowlisted ZIP, reports, README or comparison PNG |

The separate preview listener serves `/p/:id/:random-capability/*` with a sandbox CSP. It never serves the application API, credentials, raw database or arbitrary host filesystem paths.
