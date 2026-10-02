# AiZone SiteMirror

Capture any public website you own or manage into a clean, editable frontend project —
with local assets, working internal links, and a visual side-by-side check against the original.

**v3 runs as one Node.js app.** Dashboard, capture API, background worker and the Chromium
browser all live in a single process, so it deploys to Hostinger Node.js hosting (or any Node
host) with no VPS, Docker or root access.

## Quick start (local)

```bash
npm ci
cp .env.example .env.local      # set ADMIN_PASSWORD
npm run dev                     # http://localhost:3000
```

Production: `npm run build && npm start`. Check the machine can capture: `npm run doctor`.

## Deploy

- **Hostinger (Node.js Web App):** follow [docs/HOSTINGER.md](docs/HOSTINGER.md) — upload, set `ADMIN_PASSWORD` and `DATA_DIR`, deploy.
- **VPS / PM2, separate capture server, Docker:** [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

Requirements: Node.js 22.17+ (24 recommended) and a persistent folder for `DATA_DIR`.

## What it does

1. **Discover** pages from the sitemap and internal links (robots.txt respected, redirects such as `example.com → www.example.com` handled).
2. **Review** the page list and pick what to capture (or skip review for automatic capture).
3. **Capture** each page in real Chromium, scrolling the full page to resolve lazy sections and scroll-triggered UI before saving the DOM.
4. **Localise** CSS, images (`srcset`, lazy images/backgrounds), fonts and icons; rewrite captured pages to clean routes such as `/about/` and `/services/web-design/`.
5. **Verify** the export against the original with pixel diffs, missing-text and overflow checks.
6. **Download** a ZIP with the site, a capture report and a manifest.

## Project layout

```
app/                     Next.js routes: dashboard, login, API, sandboxed preview
components/ui/           Design-system primitives (buttons, dialogs, selects, tabs…)
components/app/          Dashboard screens (overview, projects, project detail, system status)
lib/                     Client API, hooks, formatting, server auth
app/globals.css          Design tokens (light/dark) and component styles
capture-service/src/     Capture engine (shared by the app and the optional standalone server)
capture-service/test/    Unit, API, lifecycle and end-to-end acceptance tests
docs/                    Deployment, architecture, limitations, audit report
```

## Tests

```bash
npm test                  # security, API, lifecycle
npm run test:acceptance   # real Chromium capture of the fixture site (redirects, assets, states, ZIP)
npm run typecheck && npm run lint
```

## Docs

- [HOSTINGER.md](docs/HOSTINGER.md) — step-by-step Hostinger deployment
- [DEPLOYMENT.md](docs/DEPLOYMENT.md) — VPS, PM2, remote capture server, Docker, all environment variables
- [ARCHITECTURE.md](docs/ARCHITECTURE.md) — how it works, security model
- [AUDIT.md](docs/AUDIT.md) — v1 → v2 audit findings
- [V3_UPGRADE.md](docs/V3_UPGRADE.md) — v1/v2 comparison and the advanced v3 merge
- [VERIFICATION.md](docs/VERIFICATION.md) — what was tested and how
- [LIMITATIONS.md](docs/LIMITATIONS.md) — what to tell clients up front

To white-label the dashboard for a client, edit `lib/brand.ts`.

Capture only websites you own or have permission to copy. SiteMirror copies the public
frontend only — never server code, databases or anything behind a login.
