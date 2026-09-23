# AiZone SiteMirror deployment

## Architecture and present deployment

The published private Site runs the React dashboard and an authenticated-to-upstream API proxy. It does **not** run Chromium. The separately supplied capture API and worker run on a Node.js server with a persistent disk. A disconnected dashboard shows setup instructions, zero production metrics and a labeled actual fixture example.

The capture service does not require paid APIs or an AI model. Running a remote server can have hosting costs; no server has been provisioned or purchased by this build.

## 1. Capture API and worker on a Linux server

Requirements: Node.js 24+, a supported Chromium host, at least 2 GB available memory for one browser worker, persistent storage, HTTPS reverse proxy, and two distinct hostnames for API and preview. Use a dedicated unprivileged OS user.

```bash
cd capture-service
npm ci --omit=dev
npx playwright install --with-deps chromium
cp .env.example .env
node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"
```

Copy the generated value into `CAPTURE_API_KEY`. Do not put it in frontend code. Set:

```dotenv
CAPTURE_API_KEY=<your-generated-secret>
DATA_DIR=/var/lib/sitemirror
PORT=4010
PREVIEW_PORT=4011
API_BIND=127.0.0.1
PREVIEW_ORIGIN=https://preview.your-domain.com
CHROMIUM_SANDBOX=true
```

Create DATA_DIR owned by the service user. Start **both** processes from capture-service (both load `.env`):

```bash
npm start
npm run worker
```

Use systemd or another process supervisor with restart-on-failure. Run one worker initially. It processes one job at a time; up to five jobs may wait. Do not run the API and worker against separate database copies. SQLite and all artifacts must share DATA_DIR. Back up the directory together; do not copy only the SQLite main file while WAL writes are active.

Configure an HTTPS reverse proxy:

```caddyfile
capture-api.your-domain.com {
  reverse_proxy 127.0.0.1:4010
}
preview.your-domain.com {
  reverse_proxy 127.0.0.1:4011
}
```

Do not configure dashboard cookies on the preview hostname or parent domain. Preview URLs contain random per-project read capabilities; treat them as shareable secrets. Preview responses are sandboxed and disable forms, frames, objects and outbound connections. Keep TLS enabled.

Production network isolation: run the capture process in a dedicated container/VM with no cloud role credentials, no host mounts except its artifact volume, and an outbound firewall denying private, link-local, metadata and reserved addresses. The application also enforces public DNS results, pins every HTTP connection to the validated address, validates redirects, blocks non-GET requests and intercepts browser resources. Container/firewall isolation remains a defense against browser vulnerabilities, WebRTC and unusual browser traffic outside normal request routing.

## 2. Connect the hosted dashboard

Set these server-side runtime values for the published Site, then deploy the saved Site version to apply them:

- `CAPTURE_API_URL`: `https://capture-api.your-domain.com`
- `CAPTURE_API_KEY`: the same secret as the service; mark as secret.

Use Sites runtime environment settings through the connected Sites tools. These are not public browser settings, and the dashboard deliberately has no input for storing this secret client-side.

Open Service setup and choose Check connection. The status distinguishes API connectivity from worker heartbeat. Then enter a website you own, confirm permission, choose Discover pages, select pages and capture. Downloads are streamed through the dashboard proxy. Captured HTML is served only by the separate preview origin.

Keep the Site owner-private. If the dashboard is shared publicly later, add application-owned authentication and authorization first. Upstream bearer authentication alone does not authorize anonymous visitors to a publicly shared dashboard proxy.

## 3. Local dashboard development

The repository includes the Sites-managed Vinext starter. In a normal developer machine use Node 24+, install pnpm and install the locked dependencies:

```bash
corepack enable
pnpm install --frozen-lockfile
```

Run Vite directly for local development outside ChatGPT Work:

```bash
pnpm exec vite --host 127.0.0.1 --port 3000
```

Cloudflare runtime variables are read by `app/api/engine/[...path]/route.ts`. Put local values in `.dev.vars` (gitignored):

```dotenv
CAPTURE_API_URL=http://127.0.0.1:4010
CAPTURE_API_KEY=<same-service-secret>
```

Open http://localhost:3000. The API and worker still run separately. The private production Site uses its own runtime environment values, not `.dev.vars`.

In ChatGPT Work use the managed Sites preview flow; do not start an additional framework server.

## Docker alternative

A Dockerfile and compose.yaml are provided. Before use, obtain the official Playwright Chromium sandbox seccomp profile and save it as `capture-service/seccomp-chromium.json`:
https://github.com/microsoft/playwright/blob/main/utils/docker/seccomp_profile.json

The profile must allow Chromium user namespaces; do not disable the browser sandbox to fix deployment. Alternatively use the native Linux service deployment above. Docker was not executed in the build environment.

Then copy `.env.example` to `.env`, set the secret and preview hostname, and run:

```bash
docker compose up --build -d
```

Both containers share the durable volume. Only loopback ports are published; the HTTPS reverse proxy exposes them. Enforce the outbound firewall policy described above.

## Limits and recovery

Default 20 pages, depth 2, 100 MB saved assets, 15-minute job runtime, two page attempts. Hard maximum 100 pages, depth 5, 200 MB saved assets, 30-minute runtime, 2,000 assets, 6,000 browser requests, 10 MB per response. Browser network byte budget is four times the asset budget to allow viewport/state reloads. Concurrency is one job per worker. Readiness uses DOMContentLoaded, bounded font wait and at most twelve scroll steps, not unbounded network idle.

Cancellation changes durable state immediately. In-flight work stops at the next bounded checkpoint. A terminated worker's lease becomes reclaimable after 45 seconds. Retry keeps captured pages and successfully downloaded assets and rebuilds/validates the export; it can retry failed downloads without fetching completed pages again.

Artifacts are intentionally retained for review. Stop the API and worker and back up DATA_DIR before manual project retention cleanup. Automatic retention deletion is not implemented.
