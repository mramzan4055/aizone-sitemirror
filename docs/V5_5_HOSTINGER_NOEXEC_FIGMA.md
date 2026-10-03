# V5.5 Hostinger EACCES / Persistent Chromium / Figma Import

## Production failure addressed

The observed Hostinger failure is `spawnSync .../chromium EACCES`. That means the bundled browser exists but the hosting filesystem rejected execution. A writable directory is not necessarily executable on managed Linux hosting.

V5.5 resolves this at the launcher layer:

1. Every bundled-browser runtime root is tested with a real executable probe **before** Chromium is inflated.
2. `EACCES` / `noexec` roots are rejected immediately.
3. Auto mode tries, in order: `CHROMIUM_RUNTIME_DIR` (if set), versioned `DATA_DIR/.chromium`, the account home cache, the project runtime folder, then `/tmp` as the last fallback.
4. The Chromium binary is chmodded to `0755` and preflighted before Playwright launch.
5. Browser extraction is keyed by the bundled package version, preventing an older stale binary from being reused after an upgrade.
6. If native shared libraries cannot start Chromium, the launcher retries with the compatibility libraries bundled by `@sparticuz/chromium`.

## Persistent browser model

The normal lifecycle is intentionally **not** browser-per-capture:

- Next.js startup instrumentation starts the embedded worker and browser supervisor.
- The supervisor pre-warms one Chromium process and keeps a tiny keeper page alive.
- Each capture creates isolated Playwright contexts/tabs.
- When the capture finishes, those contexts/tabs are closed, but Chromium stays connected.
- During idle time an active health probe verifies that a new page can still be created.
- Chromium is replaced only on a real disconnect, failed health probe, failed diagnostic, or app shutdown.
- Browser infrastructure failures requeue the durable capture up to three times by default, resuming from checkpoints.

If Hostinger restarts the whole Node application, its child processes are necessarily gone; the new Node process automatically pre-warms a new Chromium child. No application can keep a child alive after its parent/container has been terminated.

## Recommended Hostinger environment

```env
ADMIN_PASSWORD=<strong password>
DATA_DIR=/home/<account>/sitemirror-data
CHROMIUM_KEEPALIVE=true
CHROMIUM_BUNDLED_MODE=auto
CHROMIUM_JOB_RECOVERY_ATTEMPTS=3
```

`CHROMIUM_RUNTIME_DIR=/home/<account>/sitemirror-runtime/chromium` is optional. Use it to force a path you know is executable; V5.5 auto mode normally finds an executable persistent root itself.

Do not set `CHROMIUM_BUNDLED_MODE=tmp` on a host that reports `/tmp/.../chromium EACCES`.

## Hostinger build configuration

The production package uses:

- `next.config.mjs` rather than a TypeScript Next config;
- `next build --webpack` rather than the default Turbopack build path;
- runtime externalization for Playwright and `@sparticuz/chromium`;
- output tracing for the Chromium package's `bin`/`build` payload.

Recommended Node version: Node 24. Minimum declared project version: 22.17.

## Figma: what the generated files actually are

`design.smfig` is SiteMirror's deterministic editable design bundle. It is **not** a native Figma `.fig` file and should not be dragged into Figma's normal file-import screen.

Figma import is performed by the bundled offline plugin:

1. Register/create the SiteMirror development plugin once in Figma Desktop and obtain the Figma-assigned plugin ID.
2. Store that value on Hostinger as `FIGMA_PLUGIN_ID`.
3. Restart/redeploy SiteMirror.
4. Run a capture and download `figma-package.zip`.
5. Its `figma-plugin-offline.zip` now contains a real `manifest.json` with that ID.
6. In Figma Desktop use **Plugins → Development → Import plugin from manifest**, select the plugin manifest, run the SiteMirror plugin, and select `design.smfig`.

When `FIGMA_PLUGIN_ID` is not configured, SiteMirror intentionally emits `manifest.template.json` + `SETUP_REQUIRED.txt`; it does not ship a fake installable manifest.

## Verification gates

- Integrated SiteMirror test suite: 44/44 pass.
- Focused Figma + mock suite: 14/14 pass.
- Figma master-v2 protocol suite: 23/23 pass plus static manifest/network checks.
- Local Chromium lifecycle smoke: one Chromium process remained connected while two isolated contexts were created and closed sequentially.

A true final acceptance gate still has to run on the target Hostinger kernel/filesystem, because only that environment can prove which writable mount is executable and what child-process/resource policy it applies.
