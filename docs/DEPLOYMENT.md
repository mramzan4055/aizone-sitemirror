# Deployment options

| Option | Best for | Processes |
| --- | --- | --- |
| **Hostinger Node.js Web App** | Most agencies — see [HOSTINGER.md](HOSTINGER.md) | 1 (all-in-one) |
| **VPS (all-in-one)** | Frequent or large captures | 1, managed by PM2 |
| **Dashboard + separate capture server** | Dashboard on shared hosting, Chromium on a VPS | 2 |
| **Local machine** | Development, one-off captures | 1 |

All options need **Node.js 22.17+** (24 recommended) and a persistent folder for `DATA_DIR`.

---

## Local

```bash
npm ci
cp .env.example .env.local        # set ADMIN_PASSWORD
npm run dev                       # http://localhost:3000
```

Production build locally: `npm run build && npm start`.
Check the machine can capture: `npm run doctor`.

## VPS (Hostinger KVM or any Ubuntu server)

```bash
# Node.js 24
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo -E bash -
sudo apt-get install -y nodejs

# App
cd /opt && sudo mkdir sitemirror && sudo chown $USER sitemirror && cd sitemirror
# upload/unzip or git clone the project here
npm ci
npx playwright install --with-deps chromium   # optional but best on a VPS (full sandbox)
cp .env.example .env.local                     # set ADMIN_PASSWORD and DATA_DIR=/var/lib/sitemirror
sudo mkdir -p /var/lib/sitemirror && sudo chown $USER /var/lib/sitemirror
npm run build
npm run doctor                                 # all checks should pass

# Keep it running
sudo npm i -g pm2
pm2 start ecosystem.config.cjs
pm2 save && pm2 startup
```

Put a reverse proxy with HTTPS in front of port 3000, for example Caddy:

```caddyfile
sitemirror.your-domain.com {
  reverse_proxy 127.0.0.1:3000
}
```

or Nginx (`proxy_set_header Host $host; proxy_set_header X-Forwarded-Proto $scheme;`).
HTTPS matters: session cookies are marked `Secure` whenever the request arrives over HTTPS.

### Hardening (recommended for public-facing VPS)

- Run as an unprivileged user; with Playwright's Chromium installed, keep `CHROMIUM_SANDBOX=auto` or `true`.
- Add an outbound firewall rule denying private, link-local and metadata ranges (169.254.169.254).
  The app already validates every DNS answer, pins sockets to the validated address and never lets
  Chromium follow redirects on its own; the firewall is defence in depth against browser bugs.

## Dashboard + separate capture server

Use this when the dashboard host cannot run Chromium.

**Capture server (VPS):**

```bash
cd capture-service
npm ci
npx playwright install --with-deps chromium
cp .env.example .env     # set CAPTURE_API_KEY (32+ chars), PREVIEW_ORIGIN, DASHBOARD_ORIGIN, EMBED_WORKER=true
npm start                # API on :4010 + isolated preview on :4011 (+ worker in-process)
```

Expose both ports through HTTPS on two hostnames (e.g. `capture.your-domain.com` → 4010 and
`preview.your-domain.com` → 4011).

**Dashboard:** set `CAPTURE_API_URL=https://capture.your-domain.com` and the same
`CAPTURE_API_KEY`. The dashboard switches to remote mode automatically and stops running its own worker.

## Docker (capture server)

```bash
cd capture-service
cp .env.example .env     # set the secret and hostnames
docker compose up --build -d
```

The compose file runs the API with the worker embedded, keeps data in a named volume and publishes
ports on loopback only. Put your HTTPS reverse proxy in front.

## Environment variables

| Name | Where | Default | Purpose |
| --- | --- | --- | --- |
| `ADMIN_PASSWORD` | dashboard | — | Required. Workspace password (8+ chars). |
| `SESSION_SECRET` | dashboard | derived | 32+ chars; decouples sessions from the password. |
| `SESSION_DAYS` | dashboard | 14 | Sign-in lifetime. |
| `DATA_DIR` | both | `~/sitemirror-data` | SQLite database, captures, extracted Chromium, extra fonts. |
| `MAX_QUEUED_JOBS` | both | 5 | Captures allowed in the queue at once. |
| `CHROMIUM_SANDBOX` | both | `auto` | `auto` tries the OS sandbox first; `true` requires it; `false` disables it. |
| `CHROMIUM_EXECUTABLE_PATH` | both | — | Force a specific Chrome/Chromium binary. |
| `CHROMIUM_KEEPALIVE` | both | `true` | Persistent browser supervisor; pre-warms and automatically recovers Chromium. |
| `CHROMIUM_BUNDLED_MODE` | both | `auto` | Noexec-aware bundled Chromium extraction: persistent executable roots first, `/tmp` last. |
| `CHROMIUM_RUNTIME_DIR` | both | auto | Optional explicit persistent executable browser cache root. |
| `CHROMIUM_TMP_DIR` | both | `/tmp` on Linux | Optional temp extraction root override. |
| `CHROMIUM_JOB_RECOVERY_ATTEMPTS` | both | `3` | Force-restart/requeue count for browser infrastructure failures, bounded 1..5. |
| `CHROMIUM_HEALTH_INTERVAL_MS` | both | `15000` | Supervisor loop interval; normally leave at default. |
| `CHROMIUM_ACTIVE_PROBE_MS` | both | `60000` | Idle active page-probe interval; catches connected-but-wedged Chromium. |
| `CHROMIUM_PROBE_TIMEOUT_MS` | both | `5000` | Active page-probe timeout. |
| `SITEMIRROR_EMBEDDED_WORKER` | dashboard | `true` | Set `false` to run no worker in the dashboard process. |
| `APP_URL` | dashboard | — | Extra allowed origin(s) for sign-in/actions behind unusual proxies. |
| `CAPTURE_API_URL`, `CAPTURE_API_KEY` | dashboard | — | Enables remote mode. |
| `PORT`, `PREVIEW_PORT`, `API_BIND`, `PREVIEW_ORIGIN`, `DASHBOARD_ORIGIN`, `EMBED_WORKER` | capture server | 4010, 4011, 127.0.0.1 | Standalone capture server settings. |

## Limits

Defaults: 50 pages, depth 2, 100 MB of assets, 15-minute runtime per job. Hard maximums: 200 pages,
depth 5, 500 MB assets, 60 minutes, 2,000 assets, 6,000 browser requests, 10 MB per file.
One capture runs at a time; others wait in the queue. Cancelled, failed and time-limited jobs resume
from their checkpoints on retry. A worker that dies mid-job releases it after 45 seconds. A Chromium disconnect or failed active idle probe is handled sooner by the persistent browser supervisor; the browser is relaunched and the durable capture is automatically requeued up to three times by default.
