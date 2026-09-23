# AiZone SiteMirror 🪞

> **Frontend Capture Workspace**: Discover, reconstruct, visually verify, and export public websites into clean, self-contained, and editable static frontend packages.

[![Production Live](https://img.shields.io/badge/Production-Live-success?style=flat-square&logo=cloudflare)](https://sitemirror.mramzan.dev)
[![Node.js](https://img.shields.io/badge/Node.js-24%2B-brightgreen?style=flat-square&logo=node.js)](https://nodejs.org)
[![Playwright](https://img.shields.io/badge/Crawler-Playwright%20Chromium-45ba4b?style=flat-square&logo=playwright)](https://playwright.dev)
[![TypeScript](https://img.shields.io/badge/TypeScript-5.x-blue?style=flat-square&logo=typescript)](https://www.typescriptlang.org)
[![Platform](https://img.shields.io/badge/Deployment-Hostinger%20%2F%20LiteSpeed-orange?style=flat-square)](https://hostinger.com)
[![Privacy](https://img.shields.io/badge/Repository-Private-red?style=flat-square)](#)

---

## 🌐 Live Deployment

- **Web Dashboard**: [https://sitemirror.mramzan.dev](https://sitemirror.mramzan.dev)
- **Health Endpoint**: [https://sitemirror.mramzan.dev/api/engine/health](https://sitemirror.mramzan.dev/api/engine/health)
- **Hosted Environment**: Hostinger CloudLinux (LiteSpeed Passenger / Node.js 24)

---

## ⚡ Highlights & Key Capabilities

- **Automated Multi-Page Discovery**: Smart recursive link extraction, XML sitemap parsing (`/sitemap.xml`), and strict `robots.txt` compliance with depth-bounded crawling controls.
- **Deep Asset Mirroring & Link Rewriting**:
  - Automatically captures images, responsive `srcset` variations, SVG icons, and web fonts.
  - Recursively resolves CSS `@import` rules, external stylesheets, and inline `url(...)` declarations.
  - Rewrites all internal links, anchors, and asset paths into localized, relative paths ready for static hosting.
- **Multi-Viewport Visual Regression Testing**:
  - Headless Chromium rendering across **Desktop** (1440×900), **Tablet** (768×1024), and **Mobile** (390×844).
  - Pixel-by-pixel visual diffing via `pixelmatch` to detect layout shifts, missing fonts, or unstyled content.
  - Side-by-side split view, difference overlay, and original source inspection directly in the dashboard.
- **Durable SQLite Queue & Worker Engine**:
  - Checkpoint-based execution allows long-running jobs to be paused, resumed, or retried seamlessly.
  - Real-time heartbeat tracking, graceful cancellation, and automatic stale-worker recovery.
  - Resource-bounded network pool with anti-DoS and SSRF request validation.
- **CloudLinux & Shared Hosting Hardened**:
  - Powered by `@sparticuz/chromium` with single-process, low-thread constraints to run smoothly under strict cPanel/CloudLinux `nproc` and memory quotas.
  - Relocated temporary storage to user space (`~/tmp`) to overcome `/tmp` `noexec` restrictions.
- **Sandboxed Isolated Previews & One-Click ZIP Export**:
  - Preview captured projects in an isolated iframe proxy without cross-origin leakage.
  - Download complete `frontend.zip` archives bundled with manifest reports and layout verification logs.

---

## 🏗 System Architecture

```
                       ┌────────────────────────────────────────────────────────┐
                       │                   Browser Client                       │
                       │           (https://sitemirror.mramzan.dev)             │
                       └──────────────────────────┬─────────────────────────────┘
                                                  │ HTTPS
                                                  ▼
                       ┌────────────────────────────────────────────────────────┐
                       │               LiteSpeed Web Server / LSNODE            │
                       │             (app/api/engine/[...path]/route.ts)        │
                       └──────────────┬───────────────────────────┬─────────────┘
                                      │ Proxy (Bearer Auth)       │ Preview Proxy
                                      ▼                           ▼
                 ┌───────────────────────────────┐   ┌───────────────────────────┐
                 │       Capture API Server      │   │   Isolated Preview Server │
                 │      (127.0.0.1:4010)         │   │      (127.0.0.1:4011)     │
                 └──────────────┬────────────────┘   └─────────────▲─────────────┘
                                │ Job Queue                        │ Read Artifacts
                                ▼                                  │
                 ┌───────────────────────────────┐                 │
                 │     Capture Worker Daemon     ├─────────────────┘
                 │     (Playwright Chromium)     │
                 │   - Page crawling & parsing   │
                 │   - Asset rewriting & save    │
                 │   - Screenshot diff engine    │
                 └──────────────┬────────────────┘
                                │
                                ▼
                 ┌───────────────────────────────┐
                 │   SQLite DB & Project Files   │
                 │      (capture-service/data)   │
                 └───────────────────────────────┘
```

---

## 📂 Repository Structure

```
├── app/                          # Next.js / Vinext React 19 Frontend Dashboard
│   ├── api/engine/[...path]/     # Reverse-proxy route for capture API & previews
│   ├── layout.tsx                # Root layout, theme providers, navigation
│   └── page.tsx                  # Interactive workspace, project cards, modals
├── capture-service/              # Standalone Node.js 24 capture engine
│   ├── src/
│   │   ├── assets.mjs            # Asset downloader, CSS/srcset parser & rewriter
│   │   ├── engine.mjs            # Playwright crawler, screenshot & diff engine
│   │   ├── paths.mjs             # Safe path normalization & hashing
│   │   ├── security.mjs          # SSRF prevention, URL & IP policy validation
│   │   ├── server.mjs            # Fastify/Node HTTP API (Port 4010)
│   │   ├── store.mjs             # SQLite project store & durable job queue
│   │   └── worker.mjs            # Background execution daemon
│   └── test/                     # API & crawler unit/acceptance test suites
├── components/                   # UI component library (shadcn/ui & Radix primitives)
├── docs/                         # In-depth architectural & deployment guides
│   ├── ARCHITECTURE.md           # Security model, request validation, isolation
│   ├── DEPLOYMENT.md             # Production setup (Node, Docker, Cloudflare, Hostinger)
│   ├── LIMITATIONS.md            # Frontend boundary notice & crawl scope
│   └── VERIFICATION.md           # Test suite execution & verification criteria
├── public/                       # Static public assets & fixture demos
├── scripts/                      # Build helpers & runtime environment shims
├── app.js                        # Production entrypoint for LiteSpeed/Passenger
├── server.cjs                    # CommonJS bootstrap for LiteSpeed / LSNODE
└── vite.config.ts                # Build configuration
```

---

## 🚀 Getting Started

### Prerequisites

- **Node.js**: `v24.0.0` or higher
- **pnpm**: `v11.x` or `v12.x` (or `npm`)

### 1. Clone & Install Dependencies

```bash
git clone https://github.com/mramzan4055/aizone-sitemirror.git
cd aizone-sitemirror

# Install frontend dependencies
pnpm install

# Install capture-service dependencies
cd capture-service
npm install
npx playwright install --with-deps chromium
cd ..
```

### 2. Configure Environment

Create `.env.local` in the project root:

```ini
CAPTURE_API_URL=http://127.0.0.1:4010
CAPTURE_API_KEY=your-secure-random-token-here
```

Create `capture-service/.env`:

```ini
PORT=4010
PREVIEW_PORT=4011
CAPTURE_API_KEY=your-secure-random-token-here
APP_ORIGIN=http://localhost:5173
PREVIEW_ORIGIN=http://localhost:5173/api/engine
```

### 3. Run Locally (3 Terminals)

**Terminal 1 — Capture API Server**:
```bash
cd capture-service
npm start
# Listening on http://127.0.0.1:4010 and http://127.0.0.1:4011
```

**Terminal 2 — Capture Worker Daemon**:
```bash
cd capture-service
npm run worker
# Polling SQLite queue for pending capture jobs...
```

**Terminal 3 — Frontend Dashboard**:
```bash
pnpm dev
# Ready on http://localhost:5173
```

Open [http://localhost:5173](http://localhost:5173) in your browser.

---

## 🧪 Testing & Quality Assurance

Run the internal test suite:

```bash
cd capture-service

# Run unit tests
npm test

# Run end-to-end acceptance test (using local fixtures)
npm run test:acceptance
```

---

## 🚢 Production Deployment

For full deployment instructions across Docker, VPS, and Cloudflare Workers, read [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

### Hostinger / LiteSpeed Shared Hosting Notes
This codebase includes out-of-the-box configuration for Hostinger CloudLinux:
- **`server.cjs`**: CommonJS wrapper to prevent `ERR_REQUIRE_ASYNC_MODULE` with LiteSpeed's `lsnode.js`.
- **`.htaccess`**: Passenger directives pre-configured to point to `app.js` with production environment keys.
- **`@sparticuz/chromium`**: Automatically extracts Chromium binaries to `~/tmp` to bypass `/tmp` `noexec` mounts.
- **Single-Process Chromium**: Employs `--single-process` and persistent browser context reuse to comply with CloudLinux process limits.

---

## ⚖️ Legal & Ethical Notice

AiZone SiteMirror is designed solely for **authorized frontend archiving, layout testing, design migration, and backup workflows**.
- The tool only downloads publicly accessible frontend HTML, CSS, JavaScript, and media assets.
- It does **not** access server-side source code (PHP, Python, etc.), databases, private API endpoints, or user credentials.
- Users must own or obtain explicit authorization from the target website owner before initiating any capture job.

---

## 📄 License

Proprietary — All rights reserved. Created for **AiZone**.
