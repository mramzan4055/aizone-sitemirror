# Persistent Chromium Supervisor (V5.5)

## Why this exists

Before V5.1 SiteMirror launched a new Chromium process for each capture job and closed that
browser when the job finished. That is correct for short-lived CLI tools, but it is a poor fit
for managed hosting: after an idle period or app revisit the server has to spawn Chromium again,
and hosts may reject or kill that new child process under resource/process pressure.

V5.1 introduced **one warm Chromium process per SiteMirror Node.js runtime**. V5.2 added an **active idle page probe**. V5.4 added Hostinger-specific launch fallback and candidate rotation. V5.5 adds noexec-aware runtime-root probing, persistent executable-root preference, versioned browser extraction and a keeper page while retaining the same process-wide browser ownership model.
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
8. A capture that loses Chromium force-restarts the suspect browser and is automatically requeued up to three times by default, resuming from durable checkpoints.
9. Before Chromium is inflated, every writable runtime root is execution-probed; a root returning `EACCES`/`noexec` is skipped immediately.
10. Auto mode prefers `CHROMIUM_RUNTIME_DIR`, versioned `DATA_DIR/.chromium`, the home cache and project runtime before `/tmp`.
11. The extracted binary is chmodded executable and preflighted; host-library failures retry with the compatibility libraries shipped by `@sparticuz/chromium`.
12. Repeated unexpected disconnects unpin the failing browser candidate so recovery can rotate to another candidate/root.
13. A small keeper page remains open with the browser process; capture contexts are still fully isolated and disposed after each job.
14. If Hostinger restarts the Node app, the same startup path launches and pre-warms a fresh Chromium child.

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
- `CHROMIUM_EXECUTABLE_PATH=...` — explicit executable override.
- `CHROMIUM_BUNDLED_MODE=auto` — `auto` (default), `tmp`, or `persistent`.
- `CHROMIUM_RUNTIME_DIR=...` — preferred persistent executable root; strongly useful when Hostinger `/tmp` is `noexec`.
- `CHROMIUM_TMP_DIR=/tmp` — optional last-resort temporary extraction root override.
- `CHROMIUM_JOB_RECOVERY_ATTEMPTS=3` — force-restart/requeue attempts after browser infrastructure failure, bounded 1..5.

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

`Test browser` verifies a new isolated context inside the warm browser. Independently, V5.5 performs the same kind of lightweight health check automatically during idle periods; a failed probe triggers one managed browser restart.

For Hostinger troubleshooting, inspect **Runtime logs** for:

- `Persistent Chromium is warm and ready.`
- `Chromium disconnected; supervisor will recover it automatically.`
- `Bundled Chromium recovered after a clean re-extraction.`
- `Rotating Chromium candidate after ... unexpected disconnects.`
- `Chromium launch failed (...)`

If Chromium repeatedly dies because the hosting account is hitting process/RAM limits, reduce
capture concurrency/pages/viewports or move the capture engine to a VPS via `CAPTURE_API_URL`.
