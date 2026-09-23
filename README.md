# AiZone SiteMirror 🪞

> **Autonomous Frontend Capture Workspace**: Discover, mirror, reconstruct, visually verify, and export public websites into clean, self-contained, and editable static frontend packages.

[![Production Live](https://img.shields.io/badge/Production-Live-success?style=flat-square&logo=cloudflare)](https://sitemirror.mramzan.dev)
[![Node.js](https://img.shields.io/badge/Node.js-24%2B-brightgreen?style=flat-square&logo=node.js)](https://nodejs.org)
[![Playwright](https://img.shields.io/badge/Crawler-Playwright%20Chromium-45ba4b?style=flat-square&logo=playwright)](https://playwright.dev)
[![TypeScript](https://img.shields.io/badge/TypeScript-5.x-blue?style=flat-square&logo=typescript)](https://www.typescriptlang.org)
[![Platform](https://img.shields.io/badge/Deployment-Hostinger%20%2F%20LiteSpeed-orange?style=flat-square)](https://hostinger.com)
[![Privacy](https://img.shields.io/badge/Repository-Private-red?style=flat-square)](#)

---

## 📑 Table of Contents

- [🌐 Live Deployment](#-live-deployment)
- [✨ Key Features & Capabilities](#-key-features--capabilities)
- [🔄 End-to-End Workflow & Lifecycle](#-end-to-end-workflow--lifecycle)
- [🏗 System Architecture & Component Model](#-system-architecture--component-model)
- [🛡 Security Model & Network Boundary](#-security-model--network-boundary)
- [🗄 Durable SQLite Queue & Worker Mechanics](#-durable-sqlite-queue--worker-mechanics)
- [🐧 Hostinger / CloudLinux / cPanel Hardening](#-hostinger--cloudlinux--cpanel-hardening)
- [🔌 API Reference & Endpoints](#-api-reference--endpoints)
- [⚙️ Environment Variables](#️-environment-variables)
- [🚀 Quickstart & Local Setup](#-quickstart--local-setup)
- [🧪 Testing & Verification](#-testing--verification)
- [⚠️ Boundaries & Known Limitations](#️-boundaries--known-limitations)
- [🗺 WordPress & Future Roadmap](#-wordpress--future-roadmap)
- [⚖️ Legal & Ethical Policy](#️-legal--ethical-policy)

---

## 🌐 Live Deployment

| Component | URL | Notes |
|---|---|---|
| **Web Dashboard** | [https://sitemirror.mramzan.dev](https://sitemirror.mramzan.dev) | Interactive React workspace & comparison viewer |
| **API Health** | [https://sitemirror.mramzan.dev/api/engine/health](https://sitemirror.mramzan.dev/api/engine/health) | Reports status of API proxy & crawler worker |
| **Hosting Platform** | Hostinger CloudLinux (LSNODE / Node.js 24) | High-performance LiteSpeed reverse-proxy stack |

---

## ✨ Key Features & Capabilities

### 1. Intelligent Multi-Page Discovery
- **Recursive Crawler**: Bounded link graph traversal up to configured depth and page quotas.
- **XML Sitemap Parser**: Automatically detects and consumes `/sitemap.xml` for complete page discovery.
- **Robots.txt Engine**: Evaluates `robots.txt` exclusions before queuing candidate pages.
- **Interactive Review**: Review discovered page candidates, exclude unwanted URLs, or capture specific sections.

### 2. Deep Asset Mirroring & Link Localization
- **Asset Harvester**: Downloads images, responsive `srcset` candidates, web fonts (WOFF2/TTF/OTF), SVG assets, and external scripts.
- **CSS Rewriting**: Recursively resolves `@import` rules, external stylesheets, inline styles, and `url(...)` background declarations.
- **Link Rewriting Engine**: Translates absolute cross-page URLs to deterministic, relative static paths (`index.html`, `about/index.html`) so exported sites run completely offline or on simple static file hosts.

### 3. Multi-Viewport Visual Regression Testing
- **Multi-Device Snapshots**: Renders pages across standard device viewports:
  - 🖥 **Desktop**: 1440 × 900
  - 📱 **Tablet**: 768 × 1024
  - 📲 **Mobile**: 390 × 844
- **Pixel-by-Pixel Verification**: Evaluates captured pages against original source pages using `pixelmatch`.
- **Dashboard Inspection Modes**:
  - **Side-by-Side**: Compare source vs. export side-by-side.
  - **Overlay Slider**: Drag slider over the rendered page to spot millimeter differences.
  - **Difference Heatmap**: Red-highlighted pixel diff map showing text shifts or missing fonts.
  - **Console & Overflow Audit**: Captures runtime console errors and CSS layout overflows.

### 4. Sandboxed Isolated Previews & ZIP Packaging
- **Isolated Preview Origin**: Preview captured pages through a dedicated proxy with strict Content Security Policy (`CSP`) preventing cross-origin script execution.
- **Clean ZIP Export**: Packages mirrored HTML, rewritten assets, verification reports, and manifest metadata into a single downloadable `frontend.zip`.

---

## 🔄 End-to-End Workflow & Lifecycle

Every capture job moves through an explicit, checkpointed state machine:

```
[queued] ──> [discovering] ──> [review] ──> [queued] ──> [capturing]
                                                              │
                                                              ▼
[ready / ready_with_warnings] <── [building] <── [validating] <── [rewriting] <── [downloading]
```

1. **Discovery Stage (`discovering`)**: Playwright navigates to the starting URL, discovers internal hyperlinks and parses `/sitemap.xml` within the specified depth and origin rules.
2. **Review Stage (`review`)**: The discovery job completes, presenting a list of discovered pages. The user can select which pages to capture.
3. **Capture Stage (`capturing`)**: Playwright visits each selected URL, waits for network idle and DOM readiness, and saves the rendered DOM.
4. **Download Stage (`downloading`)**: The asset pipeline fetches all referenced media, fonts, stylesheets, and scripts through a validated, rate-limited network pool.
5. **Rewriting Stage (`rewriting`)**: Cheerio and PostCSS rewrite all asset references and internal hyperlinks into localized, relative paths.
6. **Validation Stage (`validating`)**: The exported site is served over a temporary local server. Playwright captures screenshots of both the original source and the local export across desktop, tablet, and mobile viewports, running `pixelmatch` comparison.
7. **Packaging Stage (`building`)**: A `frontend.zip` archive is assembled with a complete manifest (`capture-manifest.json`), validation report, and project summary.

---

## 🏗 System Architecture & Component Model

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

### Component Responsibilities

| Component | Responsibility | Tech Stack |
|---|---|---|
| `app/page.tsx` | Interactive capture dashboard, project manager, modal wizards, layout diff viewer | React 19, TypeScript, TailwindCSS, Radix UI |
| `app/api/engine/[...path]/route.ts` | Authenticated proxy to capture service, reverse-proxy origin validation, preview streaming | Next.js / Vinext Server Route |
| `capture-service/src/server.mjs` | REST API for project lifecycle & isolated preview capability server | Node.js 24, HTTP/Fastify patterns |
| `capture-service/src/worker.mjs` | Background job poller, atomic lease holder, heartbeat monitor, task executor | Node.js 24 Daemon |
| `capture-service/src/store.mjs` | SQLite migrations, atomic job claims, state transitions, JSON checkpoints | Node built-in `node:sqlite` |
| `capture-service/src/engine.mjs` | Playwright browser automation, screenshot diffing, multi-viewport rendering | Playwright, `@sparticuz/chromium`, `pixelmatch` |
| `capture-service/src/assets.mjs` | HTML/CSS parsing, responsive srcset resolution, font and stylesheet downloads | Cheerio, PostCSS, parse-srcset |
| `capture-service/src/security.mjs` | Public IP validation, DNS pinning, anti-SSRF protections, safe fetch transport | Node HTTP / TLS / DNS |
| `capture-service/src/paths.mjs` | Traversal prevention, content hashing, relative path calculation | Pure functions |

---

## 🛡 Security Model & Network Boundary

The capture service handles untrusted public websites and is built with defensive isolation:

1. **Anti-SSRF & DNS Pinning (`security.mjs`)**:
   - Resolves target hostnames against public DNS.
   - Strictly blocks private IP ranges (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.0.0/16`, loopback, IPv6 link-local, and cloud metadata endpoints like `169.254.169.254`).
   - Pins every HTTP socket directly to the validated IP to prevent DNS rebinding attacks.
   - Re-evaluates every HTTP redirect against the same public network policy.
2. **Sanitized Browser Isolation**:
   - Cookies, local storage, authorization headers, and session tokens from target websites are completely discarded.
   - Non-GET browser requests are blocked.
   - WebRTC is constrained with `--force-webrtc-ip-handling-policy=disable_non_proxied_udp`.
3. **Sandboxed Capability Preview**:
   - Preview URLs include a random 96-bit capability token: `/p/:id/:capability/*`.
   - Served with `Content-Security-Policy: sandbox allow-same-origin allow-scripts` to block forms, parent framing, and unauthorized storage access.
4. **API Proxy Origin Validation**:
   - State-modifying requests (`POST`) reject unauthorized cross-origin requests by validating against `Host` and `X-Forwarded-Host` headers.

---

## 🗄 Durable SQLite Queue & Worker Mechanics

The capture engine uses Node 24’s native `node:sqlite` module without third-party native binary dependencies:

- **Atomic Job Claims**: Workers acquire jobs using atomic SQL transactions with a **45-second lease**.
- **Heartbeat & Zombie Recovery**: The worker continuously updates a heartbeat timestamp. If a worker process dies abruptly, stale jobs are automatically recycled by the next active worker.
- **Checkpoints**: Progress is saved per page and asset. If a job fails or is cancelled, clicking **Retry** resumes from the last completed checkpoint rather than re-downloading existing assets.
- **Concurrency**: SQLite runs in **WAL (Write-Ahead Logging)** mode with busy timeout handling, allowing the API server and worker daemon to read and write concurrently without database locks.

---

## 🐧 Hostinger / CloudLinux / cPanel Hardening

Standard Chromium distributions fail on shared hosting (CloudLinux / cPanel) due to strict OS limits. AiZone SiteMirror includes specialized hardening:

1. **Self-Contained Chromium (`@sparticuz/chromium`)**:
   - Automatically provides Linux Chromium binaries bundled with all necessary GUI shared libraries (e.g. `libatk-bridge-2.0.so.0`), eliminating missing system package errors.
2. **Single-Process Execution (`--single-process`)**:
   - Default Chromium spawns dozens of processes, exceeding CloudLinux `nproc` limits (~50-100 threads/processes) and throwing `pthread_create: Resource temporarily unavailable (11)`.
   - SiteMirror configures `--single-process`, `--no-zygote`, and `--disable-gpu` to remain comfortably within resource quotas.
3. **Persistent Browser Context Caching**:
   - In Chromium single-process mode, calling `browserContext.close()` destroys the main browser thread. SiteMirror caches browser contexts per viewport and closes only individual tab pages (`page.close()`).
4. **Relocated `/tmp` Directory**:
   - Shared hosting mounts `/tmp` with `noexec`, preventing Chromium binary execution (`EACCES`).
   - SiteMirror automatically redirects `TMPDIR` to user home storage (`~/tmp`) where execution permissions are enabled.
5. **LiteSpeed / LSNODE Top-Level Await Compatibility**:
   - LiteSpeed's Passenger runner uses synchronous `require()`. SiteMirror provides `server.cjs` as a CommonJS wrapper that dynamically boots the server without triggering `ERR_REQUIRE_ASYNC_MODULE`.

---

## 🔌 API Reference & Endpoints

All capture API requests require `Authorization: Bearer <CAPTURE_API_KEY>`.

### Project Lifecycle Endpoints

#### 1. Service Health
- **Endpoint**: `GET /api/health`
- **Response**:
```json
{
  "ok": true,
  "service": "aizone-sitemirror",
  "worker": {
    "online": true,
    "lastHeartbeat": 1790156865551
  }
}
```

#### 2. Create Discovery Job
- **Endpoint**: `POST /api/projects`
- **Request Body**:
```json
{
  "url": "https://example.com",
  "name": "My Project",
  "settings": {
    "mode": "multi",
    "depth": 2,
    "maxPages": 20,
    "viewports": ["desktop", "mobile"],
    "scripts": "safe"
  }
}
```

#### 3. Start Capture of Selected Pages
- **Endpoint**: `POST /api/projects/:id/capture`
- **Request Body**:
```json
{
  "pages": [
    "https://example.com/",
    "https://example.com/about",
    "https://example.com/contact"
  ]
}
```

#### 4. Cancel or Retry
- **Endpoint**: `POST /api/projects/:id/cancel`
- **Endpoint**: `POST /api/projects/:id/retry`

#### 5. Download Artifacts
- **Endpoint**: `GET /api/projects/:id/file?name=frontend.zip`
- **Supported file names**:
  - `frontend.zip`: Complete mirrored site package
  - `capture-manifest.json`: List of captured pages and assets
  - `verification-results.json`: Layout comparison scores and diff data

---

## ⚙️ Environment Variables

### Frontend Dashboard (`.env.local`)
| Variable | Description | Example |
|---|---|---|
| `CAPTURE_API_URL` | Upstream Capture API base URL | `http://127.0.0.1:4010` |
| `CAPTURE_API_KEY` | Shared secret bearer token | `e8f4a13c9b72d80e15f3a...` |
| `LOCAL_PREVIEW_URL` | Upstream Isolated Preview server | `http://127.0.0.1:4011` |

### Capture Service (`capture-service/.env`)
| Variable | Description | Default |
|---|---|---|
| `PORT` | API HTTP port | `4010` |
| `PREVIEW_PORT` | Isolated preview HTTP port | `4011` |
| `API_BIND` | IP bind interface | `127.0.0.1` |
| `CAPTURE_API_KEY` | Shared secret bearer token | *(Required)* |
| `DATA_DIR` | SQLite & project artifact path | `./data` |
| `APP_ORIGIN` | Allowed dashboard origin | `https://sitemirror.mramzan.dev` |
| `PREVIEW_ORIGIN` | Public base URL for previews | `https://sitemirror.mramzan.dev/api/engine` |
| `CHROMIUM_SANDBOX` | Enable OS chromium sandbox | `false` on CloudLinux |

---

## 🚀 Quickstart & Local Setup

### Prerequisites
- **Node.js**: `v24.0.0` or higher
- **pnpm**: `v11.x` or `v12.x`

### 1. Clone & Install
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

### 2. Configure Environment Keys
Generate a 64-character token:
```bash
node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"
```

Set this token as `CAPTURE_API_KEY` in both `.env.local` and `capture-service/.env`.

### 3. Launch Services (3 Terminals)

**Terminal 1 — Capture API Server**:
```bash
cd capture-service
npm start
```

**Terminal 2 — Capture Worker**:
```bash
cd capture-service
npm run worker
```

**Terminal 3 — Frontend Dashboard**:
```bash
pnpm dev
```

Open [http://localhost:5173](http://localhost:5173) in your browser.

---

## 🧪 Testing & Verification

The capture service includes a self-contained acceptance fixture suite:

```bash
cd capture-service

# Run unit tests (security, assets, paths, store)
npm test

# Run end-to-end acceptance test
npm run test:acceptance
```

The acceptance test starts a controlled local fixture server, tests robots.txt parsing, link extraction, asset downloading, relative link rewriting, screenshot diffing, and ZIP generation with zero external network access.

---

## ⚠️ Boundaries & Known Limitations

- **Frontend-Only Scope**: Generates static HTML/CSS/JS frontend snapshots. Does **not** extract server-side source code (PHP, Python, Ruby), databases, CMS admin dashboards, or private backend APIs.
- **Dynamic Applications**: Single-page applications relying on live backend WebSockets, streaming media, or authenticated session state require manual reconstruction for interactive state.
- **Anti-Bot & CAPTCHAs**: Sites protected by Cloudflare Turnstile, reCAPTCHA, or aggressive bot blockers cannot be crawled autonomously without human intervention.
- **Viewport Layouts**: Sites that serve completely different DOM structures based on server-side user-agent sniffing (rather than CSS responsive media queries) may require separate viewport-specific captures.

---

## 🗺 WordPress & Future Roadmap

- [ ] **WordPress Theme Exporter**: Convert captured static HTML/CSS into a ready-to-install classic WordPress theme (`style.css`, `header.php`, `footer.php`, `index.php`).
- [ ] **Gutenberg Block Converter**: Transform repetitive layout sections into custom Gutenberg blocks.
- [ ] **S3 / R2 Object Storage Adapter**: Offload SQLite project files and artifacts to Cloudflare R2 or Amazon S3.
- [ ] **Scheduled Archive Snapshots**: Recurring cron captures for tracking frontend changes over time.

---

## ⚖️ Legal & Ethical Policy

AiZone SiteMirror is designed exclusively for **authorized web migrations, design archiving, backup creation, and QA testing**.
- Respect copyright and intellectual property rights.
- Always obtain explicit permission from the website owner before capturing public frontends.
- Do not use this tool to bypass access controls or mirror restricted content.

---

## 📄 License

Proprietary — All rights reserved. Created for **AiZone**.
