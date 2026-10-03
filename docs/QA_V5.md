# V5 QA gates and release status

Status is intentionally evidence-based. A gate is not marked passed simply because source code exists.

## A — Protocol / deterministic core: PASS

- Supplied master starter suite: **23/23 tests pass** under Node 22.16 in this build environment.
- Integrated V5.3 full dependency-light suite: **40/40 tests pass** (including responsive snapshot selection, clean split packaging, readable HTML, resilient motion recovery, three-attempt transient retries, Figma stable-ID and persistent Chromium supervisor regressions).
- Focused Figma protocol/static suite: **12/12 tests pass**.
- Executable first-party mock-Figma adapter suite: **2/2 tests pass** (moved stable-ID re-parenting and source-delete/designer-edit conflict preservation).
- Deterministic SMFIG bundle round-trip and corruption detection tested.
- Stable project/screen/node lineage tested.
- Smart merge planner tests source-only, user-only and conflict cases.
- Invalid historical `ImagePaint STRETCH` is rejected.
- Offline manifest assertion verifies `networkAccess.allowedDomains = ["none"]`.
- Offline plugin packaging supports deployment-time injection of a Figma-assigned
  `FIGMA_PLUGIN_ID`; no fabricated plugin ID is shipped as a production assumption.

## B — Static integration / syntax: PASS when release script output is clean

Release QA checks all `.mjs`/`.js` syntax, all JSON files, TS/TSX syntax parsing, required source-of-truth files, Figma downloads/service wiring and archive cleanliness. See `docs/QA_V5_RELEASE_RESULTS.txt` in the packaged release for the exact run.

## C — Current Figma Desktop/Web runtime: OPEN

Must be executed in Figma before declaring production certification:

- import a real `.smfig` binary with images/fonts/video fallbacks;
- verify Auto Layout/Grid properties on imported nodes;
- verify CSS variable collection and variable-font fallback;
- verify components, observed-state variants and SLOT properties;
- verify `setReactionsAsync` internal navigation;
- verify Smart Update preserves real designer edits;
- re-import the exact same revision and confirm idempotence;
- confirm the Figma-assigned plugin ID is injected into the packaged manifest on the target environment;
- export imported golden screens to PNG and compare with bundled reference screenshots.

## D — Capture regression: PARTIAL / environment-blocked here

The dependency-light control-plane/API/security/lifecycle tests are included in the integrated **40/40** passing suite. V5.3 retains the persistent-Chromium/active idle-probe regressions and adds export-fidelity, motion-recovery, transient-retry and split-packaging regressions (singleton reuse, target-closed classification, startup/no-final-close wiring). The full real Chromium/build/typecheck gates require a complete dependency install and a compatible runtime. This source package specifies Node >=22.17; the audit container is Node 22.16 and the package registry was unavailable during the audit.

The final audit attempted each blocked gate once:

- `npm run typecheck` -> blocked because `@types/node` is not installed in the intentionally-clean release workspace;
- `npm run build` -> blocked because the Next.js package is not installed;
- `npm run test:acceptance` -> blocked at startup because `jszip`/browser dependencies are not installed.

These are environment/dependency blockers, **not passing results**. Run `npm ci`, `npm run typecheck`, `npm run build`, `npm run doctor`, and `npm run test:acceptance` on Node 24 in the deployment/staging environment before production certification.


### V5.3 Hostinger Chromium staging gate

After deployment on Node 24, verify that System Status reports a connected persistent Chromium,
close the local browser completely, reopen the original URL later, and confirm the backend browser
is still warm. Then run two captures separated by an idle period without manually restarting the
app/browser. Runtime logs should show startup prewarm and, if a child is killed, automatic recovery.
A managed-host platform-level process/RAM kill cannot be overridden by application code; repeated
platform kills require the VPS/remote-capture topology documented in `docs/HOSTINGER.md`.

## E — Performance: OPEN

Required corpus gates from the master pack remain:

- 10k-node ordinary document;
- 50k-node stress document;
- large bundled asset streaming without UI message-queue blowup;
- Smart Re-import on large files;
- capture memory/CPU limits on target Hostinger plan.

## F — Security: STATIC PASS / RUNTIME PEN TEST OPEN

Static implementation includes offline CSP, deterministic bounded bundle parsing, asset byte budgets, local hashes plus UI-side byte hashing, sandbox asset ID/hash/MIME checks, parsed server SVG sanitization, conservative importer-side SVG refusal/fallback, secret-like URL scrubbing, no third-party converter runtime and no live-link network permission in the production plugin. Runtime malicious-corpus testing in Figma remains required.

## Golden corpus recommendation

Use at least: static marketing site; Next.js app-router site; Elementor/WordPress site; CSS Grid-heavy dashboard; variable-font editorial site; SVG/icon-heavy site; Framer/GSAP animation site; video-hero site; responsive mega-menu; component-state/accordion/tabs site; long page; and a deliberately hostile SVG/oversized bundle fixture.


## V5.4 Hostinger Chromium regression gate

V5.4 adds dependency-light regression assertions that verify the bundled browser launcher retains `--single-process` and `--no-zygote`, inherits `process.env`, exposes temporary and persistent extraction candidates, includes a compatibility-library profile, preflights the executable, force-restarts crash recovery and rotates repeatedly disconnecting candidates. In the audit environment the directly runnable regression subset passes **40/40**.

Production staging still requires one Hostinger `Test browser` run after deploy because only the target hosting kernel/mount/library policy can prove a child Chromium binary is executable there.

## V5.5 Hostinger noexec + Figma packaging gate

V5.5 adds regression assertions for executable-root probing, persistent-root ordering, versioned browser cache, keeper-page lifecycle, native ESM Next configuration, webpack production build configuration, SMFIG-vs-native-FIG clarity and valid/template plugin-manifest packaging. Current dependency-light release results: **44/44 integrated tests**, **14/14 focused Figma/mock tests**, and **23/23 master protocol tests**. See `docs/QA_V5_5_RELEASE_RESULTS.txt`.
