# Deploying SiteMirror V5.5 on Hostinger

SiteMirror runs as a server-side Next.js/Node.js application. In the normal Hostinger setup the
dashboard, API, durable queue/worker and the **persistent Chromium supervisor** all live inside the
same Hostinger-managed Node.js server process.

V5.5 does **not** depend on an SSH terminal staying open and does not use `nohup`, a browser tab,
or a manually-started Chromium process. Closing your local browser or leaving the application URL
does not stop the backend.

> Important hosting boundary: Hostinger Web/Cloud plans manage the Node.js app process for you but
> do not expose the same OS-level service control as a VPS. SiteMirror therefore keeps Chromium as
> a supervised child of the managed Node process. For an absolute OS-level 24/7 daemon guarantee,
> use a Hostinger VPS with PM2/systemd and optionally point the dashboard to it with
> `CAPTURE_API_URL`.

## 1. Upload

Upload the project without `node_modules`, `.next`, runtime data or test output. The delivery ZIP
is already clean.

## 2. Node.js Web App settings

Create/redeploy the application as a **server-side Node.js / Next.js** web app.

| Setting | Value |
| --- | --- |
| Node.js | **24.x recommended** (22.17+ supported by SiteMirror) |
| Build command | `npm run build` |
| Start command | `npm start` / Hostinger-detected Next.js server start |
| Persistent data | `DATA_DIR` outside deployment build folders |

Hostinger deployments can replace build folders, therefore captures and the bundled Chromium
extraction belong in `DATA_DIR`, not inside `.next` or the current deployment directory.

## 3. Environment variables

Required/recommended:

| Name | Value | Notes |
| --- | --- | --- |
| `ADMIN_PASSWORD` | strong 8+ char password | Required. |
| `DATA_DIR` | e.g. `/home/u123456789/sitemirror-data` | Strongly recommended. |
| `SESSION_SECRET` | 32+ random chars | Recommended. |
| `CHROMIUM_KEEPALIVE` | `true` | Default; keeps the warm browser supervisor enabled. |
| `CHROMIUM_SANDBOX` | `auto` | Default; managed hosting usually falls back safely when OS sandbox is unavailable. |
| `CHROMIUM_BUNDLED_MODE` | `auto` | Probe persistent executable roots first; use `/tmp` only as the last fallback. |
| `CHROMIUM_RUNTIME_DIR` | auto | Optional forced persistent executable Chromium cache path when Hostinger reports `EACCES`/`noexec`. |
| `CHROMIUM_JOB_RECOVERY_ATTEMPTS` | `3` | Force-restart/requeue attempts after browser infrastructure failures; bounded 1..5. |

Optional tuning (defaults are normally best):

```text
CHROMIUM_HEALTH_INTERVAL_MS=15000
CHROMIUM_ACTIVE_PROBE_MS=60000
CHROMIUM_PROBE_TIMEOUT_MS=5000
CHROMIUM_PREWARM_DELAY_MS=1200
CHROMIUM_RECOVERY_BASE_MS=1000
CHROMIUM_RECOVERY_MAX_MS=30000
CHROMIUM_BUNDLED_MODE=auto
CHROMIUM_JOB_RECOVERY_ATTEMPTS=3
```

Do not set `CAPTURE_API_URL` for the all-in-one managed Hostinger deployment. Set it only when the
capture engine runs on a separate VPS/server.

## 4. What happens after deploy/restart

1. Hostinger starts the server-side Node.js app.
2. Next.js instrumentation starts the durable capture worker.
3. SiteMirror starts the Chromium supervisor automatically.
4. Chromium is pre-warmed without waiting for the first user capture.
5. The System Status page should report **Chromium connected · persistent supervisor on**.
6. Later visits to the original URL reuse that already-running backend browser.

No manual Chromium command is required after deploy or after a normal Hostinger app restart.

## 5. Automatic recovery behavior

- **Frontend/browser tab closed:** no effect; Chromium is backend-owned.
- **Capture finishes:** only the job's isolated contexts close; Chromium stays running.
- **Chromium crash/disconnect:** Playwright's disconnect event triggers bounded automatic relaunch.
- **Connected-but-wedged after idle:** the V5.5 active page probe detects that Chromium cannot actually serve a page and restarts it automatically.
- **Crash during a capture:** the suspect browser is force-restarted and the durable job is automatically requeued up to three times by default, resuming from checkpoints.
- **Bundled launch compatibility:** auto mode execution-probes persistent roots first (`CHROMIUM_RUNTIME_DIR`, `DATA_DIR`, home cache, project runtime) and uses `/tmp` only as a last fallback; `EACCES`/`noexec` roots are skipped, executable permissions are repaired and missing host libraries trigger a compatibility-library retry.
- **Node app/hosting restart:** startup instrumentation launches the supervisor again.
- **Port conflict:** embedded Chromium uses Playwright pipe transport, not a fixed debugging port.

## 6. First production verification

After redeploy:

1. Open **System status**.
2. Wait a few seconds for startup pre-warm.
3. Confirm Chromium shows connected/persistent.
4. Click **Test browser** once. A healthy result should say the browser is already warm or was
   recovered automatically.
5. Close the local browser completely.
6. Reopen the original URL later and confirm System Status still shows Chromium connected.
7. Run a small capture, then leave the app and return; start another capture without restarting
   the server or running commands.
8. Check Hostinger Runtime logs for supervisor startup/recovery messages.

## 7. If Hostinger still kills Chromium

A managed hosting plan can impose hard RAM/process limits. SiteMirror can relaunch Chromium while
the Node runtime is alive, but it cannot override a platform-level kill/suspension policy.

If Runtime logs show repeated browser exits or the account reaches process/RAM limits:

1. keep one capture worker/job at a time;
2. reduce selected viewports/pages for large jobs;
3. use Node 24 and the latest deployment so Hostinger's current Next.js process optimization is
   applied;
4. if the workload is customer-facing or frequent, move only the capture service to a Hostinger
   VPS and set `CAPTURE_API_URL` + `CAPTURE_API_KEY` on the dashboard app.

On a VPS, use PM2/systemd for the Node capture service so the OS restarts it after reboot; the
SiteMirror Chromium supervisor then handles browser-level restarts inside that service.

## 8. Troubleshooting table

| Symptom | What V5.5 does / what to check |
| --- | --- |
| `Target page, context or browser has been closed` | Classed as browser infrastructure failure; SiteMirror force-restarts Chromium, rotates bad candidates when needed and requeues the job up to three times by default. |
| `spawnSync ... EACCES` or `/tmp/.../chromium` cannot execute | V5.5 probes each runtime root before extraction, skips noexec roots and moves to persistent executable storage. Set `CHROMIUM_RUNTIME_DIR` only if you want to force a known-good path. |
| Bundled Chromium fails only after deploy/restart | Browser extraction is versioned; stale cache is not reused across package versions, and failed executable candidates rotate automatically. |
| Browser status stays connected but captures fail after idle | Active idle probes should increment `last probe`/failure state and force a restart; inspect Runtime logs and confirm the probe env vars are not disabled. |
| Browser status says recovering | Leave the Node app running; recovery uses bounded backoff. Check Runtime logs for the last launch error. |
| Repeated browser death under load | Likely hosting resource/process limit; reduce capture size or use VPS capture mode. |
| Shared-library launch error | SiteMirror retries the same binary with the package compatibility libraries before rotating to the alternate extraction root. |
| Node version error | Select Node 24 (or at minimum 22.17+) and redeploy. |
| Non-Latin fonts render incorrectly | Put needed `.ttf` files in `DATA_DIR/fonts`, then restart the Node app. |

See `docs/CHROMIUM_SUPERVISOR.md` for the exact lifecycle and recovery model.
