# V5.4 Hostinger Chromium Recovery

V5.4 hardens the browser bootstrap used by SiteMirror on managed Linux hosts while preserving the V5.3 capture, motion and Figma engines.

## Launch order

1. `CHROMIUM_EXECUTABLE_PATH` when explicitly configured.
2. A Playwright-managed Chromium if one is actually installed.
3. Executable system Chrome/Chromium paths.
4. Bundled `@sparticuz/chromium` in **auto** mode:
   - `/tmp/sitemirror-chromium` first;
   - `DATA_DIR/.chromium` second.

Each bundled root gets one clean re-extraction before SiteMirror moves to the next candidate. Set `CHROMIUM_BUNDLED_MODE=tmp` or `persistent` only when a host requires a fixed strategy.

## Bundled launch profiles

The package's serverless process flags are preserved, including `--single-process` and `--no-zygote`. SiteMirror removes only vendor flags that deliberately disable browser web-security boundaries. The first launch uses host-native libraries. If that fails, the same candidate is retried with the package's compatibility library directory added to `LD_LIBRARY_PATH`.

Before Playwright attaches, the extracted executable is preflighted with a short `--version` invocation. Loader/permission/architecture failures therefore become actionable diagnostics and also trigger the alternate candidate instead of being hidden behind a generic TargetClosed error.

## Recovery behavior

- One browser remains process-wide and warm.
- A failed idle probe forces replacement.
- A browser-crash job force-restarts the browser and requeues from durable checkpoints.
- Default job browser recovery is three attempts; tune 1..5 with `CHROMIUM_JOB_RECOVERY_ATTEMPTS`.
- If the same resolved browser candidate disconnects unexpectedly twice, it is unpinned so recovery can re-discover another browser/root.
- The supervisor still uses bounded exponential backoff between failed startup/recovery attempts.

## Recommended Hostinger values

```text
CHROMIUM_KEEPALIVE=true
CHROMIUM_SANDBOX=auto
CHROMIUM_BUNDLED_MODE=auto
CHROMIUM_JOB_RECOVERY_ATTEMPTS=3
```

Normally leave `CHROMIUM_TMP_DIR` unset; Linux auto mode uses `/tmp`. No manual Chromium command or persistent SSH session is required.

## Security boundary

Bundled Chromium on restricted managed hosting runs without the Chromium OS sandbox. SiteMirror keeps request/network policy enforcement and does not retain `--disable-web-security` or `--allow-running-insecure-content` from the vendor argument set. For heavy untrusted multi-user capture workloads, a VPS/container with a normal sandboxed system Chromium remains the stronger isolation model.
