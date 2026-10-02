# Persistent Chromium Supervisor (V5.1)

## Why this exists

Before V5.1 SiteMirror launched a new Chromium process for each capture job and closed that
browser when the job finished. That is correct for short-lived CLI tools, but it is a poor fit
for managed hosting: after an idle period or app revisit the server has to spawn Chromium again,
and hosts may reject or kill that new child process under resource/process pressure.

V5.1 changes the lifecycle to **one warm Chromium process per SiteMirror Node.js runtime**.
Captures create isolated browser contexts and close only those contexts. The Chromium process is
owned by the backend supervisor, not by the user's frontend/browser tab.

## Lifecycle

1. The Hostinger-managed Node.js server starts.
2. `instrumentation.ts` starts the capture worker and `startBrowserSupervisor()`.
3. After the configurable pre-warm delay, the supervisor resolves and launches Chromium.
4. Capture jobs call `ensureBrowser()` and reuse the same connected browser.
5. Each job creates/tears down its own browser contexts; it never closes the shared browser.
6. A Playwright `disconnected` event schedules automatic relaunch with bounded exponential backoff.
7. A capture that loses Chromium is automatically requeued up to two times and resumes from
   durable checkpoints.
8. If a persisted bundled Chromium extraction is stale/corrupt after a hosting restart/update,
   SiteMirror deletes only `DATA_DIR/.chromium`, re-extracts it and retries once automatically.
9. If Hostinger restarts the Node app, the same startup path pre-warms Chromium again.

## No fixed Chromium port

Embedded mode uses Playwright's **pipe transport**. There is no fixed remote-debugging port to
become stale or collide with another process. Remote `CAPTURE_API_URL` mode uses the HTTP capture
service URL, not a Chromium debugging port.

## Environment variables

- `CHROMIUM_KEEPALIVE=true` — default; enable persistent supervision.
- `CHROMIUM_HEALTH_INTERVAL_MS=15000` — process connection health interval.
- `CHROMIUM_PREWARM_DELAY_MS=1200` — delay after Node startup before the first browser launch.
- `CHROMIUM_RECOVERY_BASE_MS=1000` — first recovery backoff.
- `CHROMIUM_RECOVERY_MAX_MS=30000` — maximum recovery backoff.
- `CHROMIUM_SANDBOX=auto` — existing sandbox behavior.
- `CHROMIUM_EXECUTABLE_PATH=...` — existing explicit executable override.

The default values are appropriate for Hostinger managed Node hosting. Do not set an extremely
short health interval; Chromium should be kept warm, not continuously probed with new pages.

## Managed Hostinger vs VPS

### Hostinger Web/Cloud Node.js Web App

Use **embedded mode**. Hostinger supervises the server-side Node.js application; SiteMirror
supervises Chromium as that application's child process. Closing a local browser tab, logging out,
or leaving the SiteMirror URL does not stop the backend worker or Chromium.

This is the strongest production-safe model available without root/systemd control. It can recover
from Chromium crashes and Node app restarts, but no application code can guarantee a child process
survives if the hosting platform kills/suspends the entire application or enforces a hard process
or RAM limit. The supervisor will restart Chromium when the managed Node runtime is alive again.

### Hostinger VPS

For a strict OS-level 24/7 service guarantee, run SiteMirror/capture service under PM2 or systemd.
Then the OS process manager restarts the Node service after crashes/reboots, and SiteMirror's own
supervisor restarts Chromium inside that service. This is the recommended topology for heavy,
frequent, or customer-facing capture workloads.

## Operational checks

System Status should show:

- Capture worker: online.
- Chromium browser: connected.
- `persistent supervisor on`.
- `pipe transport`.
- automatic restart count when recovery has happened.

`Test browser` no longer launches and then destroys a disposable browser. It verifies a new
isolated context inside the warm browser. If that probe fails, it performs one managed browser
restart and tries again.

For Hostinger troubleshooting, inspect **Runtime logs** for:

- `Persistent Chromium is warm and ready.`
- `Chromium disconnected; supervisor will recover it automatically.`
- `Bundled Chromium recovered after a clean re-extraction.`
- `Chromium launch failed (...)`

If Chromium repeatedly dies because the hosting account is hitting process/RAM limits, reduce
capture concurrency/pages/viewports or move the capture engine to a VPS via `CAPTURE_API_URL`.
