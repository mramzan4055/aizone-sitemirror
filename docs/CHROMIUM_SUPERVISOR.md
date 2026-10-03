# Persistent Chromium Supervisor (V5.3)

## Why this exists

Before V5.1 SiteMirror launched a new Chromium process for each capture job and closed that
browser when the job finished. That is correct for short-lived CLI tools, but it is a poor fit
for managed hosting: after an idle period or app revisit the server has to spawn Chromium again,
and hosts may reject or kill that new child process under resource/process pressure.

V5.1 introduced **one warm Chromium process per SiteMirror Node.js runtime**. V5.2 added an **active idle page probe** and V5.3 retains that recovery model so a browser that still reports connected but is internally wedged is replaced automatically.
Captures create isolated browser contexts and close only those contexts. The Chromium process is
owned by the backend supervisor, not by the user's frontend/browser tab.

## Lifecycle

1. The Hostinger-managed Node.js server starts.
2. `instrumentation.ts` starts the capture worker and `startBrowserSupervisor()`.
3. After the configurable pre-warm delay, the supervisor resolves and launches Chromium.
4. Capture jobs call `ensureBrowser()` and reuse the same connected browser.
5. Each job creates/tears down its own browser contexts; it never closes the shared browser.
6. While idle, the supervisor periodically creates a tiny isolated page, reads it and closes it. If this active probe fails, the browser is restarted even when Playwright still reports it connected.
7. A Playwright `disconnected` event schedules automatic relaunch with bounded exponential backoff.
8. A capture that loses Chromium is automatically requeued up to two times and resumes from
   durable checkpoints.
9. If a persisted bundled Chromium extraction is stale/corrupt after a hosting restart/update,
   SiteMirror deletes only `DATA_DIR/.chromium`, re-extracts it and retries once automatically.
10. If Hostinger restarts the Node app, the same startup path pre-warms Chromium again.

## No fixed Chromium port

Embedded mode uses Playwright's **pipe transport**. There is no fixed remote-debugging port to
become stale or collide with another process. Remote `CAPTURE_API_URL` mode uses the HTTP capture
service URL, not a Chromium debugging port.

## Environment variables

- `CHROMIUM_KEEPALIVE=true` — default; enable persistent supervision.
- `CHROMIUM_HEALTH_INTERVAL_MS=15000` — lightweight supervisor interval.
- `CHROMIUM_ACTIVE_PROBE_MS=60000` — minimum idle time between active page/context health probes.
- `CHROMIUM_PROBE_TIMEOUT_MS=5000` — timeout for the active page health probe.
- `CHROMIUM_PREWARM_DELAY_MS=1200` — delay after Node startup before the first browser launch.
- `CHROMIUM_RECOVERY_BASE_MS=1000` — first recovery backoff.
- `CHROMIUM_RECOVERY_MAX_MS=30000` — maximum recovery backoff.
- `CHROMIUM_SANDBOX=auto` — existing sandbox behavior.
- `CHROMIUM_EXECUTABLE_PATH=...` — existing explicit executable override.

The default values are appropriate for Hostinger managed Node hosting. The active probe only runs while no capture worker is actively using Chromium; do not set an extremely short interval.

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
- active-probe timestamps/failure count plus automatic restart count when recovery has happened.

`Test browser` verifies a new isolated context inside the warm browser. Independently, V5.3 performs the same kind of lightweight health check automatically during idle periods; a failed probe triggers one managed browser restart.

For Hostinger troubleshooting, inspect **Runtime logs** for:

- `Persistent Chromium is warm and ready.`
- `Chromium disconnected; supervisor will recover it automatically.`
- `Bundled Chromium recovered after a clean re-extraction.`
- `Chromium launch failed (...)`

If Chromium repeatedly dies because the hosting account is hitting process/RAM limits, reduce
capture concurrency/pages/viewports or move the capture engine to a VPS via `CAPTURE_API_URL`.
