# SiteMirror audit & v2 changelog

## V5.5 Hostinger EACCES/noexec + Figma import audit

The production error was no longer a generic Playwright `TargetClosedError`: Hostinger returned `EACCES` while executing the extracted `/tmp/.../chromium` binary. V5.5 treats this as an execution-root failure. It probes each candidate filesystem with a real executable, skips `noexec` roots, repairs executable mode, prefers persistent user-owned runtime roots, versions the extraction cache and leaves `/tmp` as a last fallback. Successful capture jobs close only contexts/tabs; the supervised Chromium process and keeper page stay alive until a real crash, health failure or Node shutdown.

The Figma audit also removed the misleading direct-upload path. SMFIG remains the editable SiteMirror interchange format, but Figma ingestion is through the local Plugin API. A ready manifest is emitted only after a real Figma-assigned plugin ID is configured; otherwise a template and explicit setup guide are generated.


## V5.4 deployed Chromium failure audit

The Hostinger production error `browserType.launch: Target page, context or browser has been closed` was traced to the bundled-browser compatibility path rather than the site-capture logic. V5.3 removed process flags that `@sparticuz/chromium` deliberately supplies for restricted/serverless hosts, launched Chromium with a reduced environment, preferred only the persistent home-directory extraction, and only attempted compatibility libraries when Playwright exposed a specific loader string. On managed hosting the real stderr can be hidden behind a generic TargetClosed message, so that fallback was not guaranteed to run.

V5.4 preserves the vendor's restricted-host process model, inherits the full Node environment, preflights the binary, tries `/tmp` and persistent extraction roots, retries with the bundled compatibility libraries regardless of whether Playwright surfaces the loader detail, force-restarts browser-crash jobs, and rotates a candidate after repeated unexpected disconnects. The previous V5.3 animation/fidelity pipeline is unchanged.

## V5.2 fidelity recovery audit

The NETSOL capture report exposed four concrete regressions: desktop was close to source while tablet/mobile lost substantial content; an exported Nuxt chunk returned 404 and hydration mismatched; Figma compilation failed with `Invalid stable ID prefix`; and the delivery ZIP contained observed-but-unused assets plus technical metadata. V5.2 addresses those paths directly rather than suppressing warnings.

The capture engine now keeps a rendered DOM snapshot for each requested viewport and chooses a content-complete canonical DOM, adaptive mode removes framework hydration runtimes from static exports, packaging writes only referenced assets, generated HTML is human-readable, and the Figma stable-ID prefix contract has explicit regression coverage. The Chromium supervisor also uses an active idle probe to detect a browser that is connected at the protocol level but unusable in practice.


## V5.1 runtime follow-up — persistent Chromium

The Hostinger field error `browserType.launch: Target page, context or browser has been closed`
exposed a lifecycle weakness left by V4/V5: the engine still launched and destroyed Chromium per
capture. V5.1 moves ownership to a process-wide browser supervisor. Next.js startup pre-warms the
browser, jobs reuse isolated contexts, disconnects trigger bounded relaunch, browser-crash jobs
requeue from checkpoints, and a stale bundled extraction gets one clean re-extraction attempt.
Embedded Playwright uses pipe transport, so no fixed Chromium debugging port is required.

This solves frontend-close/idle/reopen behavior while the Hostinger Node runtime is alive and
automatically restores Chromium after a managed app restart. It does not pretend Web/Cloud hosting
provides systemd/PM2-level OS control; strict 24/7 service-manager guarantees require the VPS
remote-capture topology. See `CHROMIUM_SUPERVISOR.md`.

> For the supplied Variant 1 + Variant 2 merge and the advanced v3 fixes, see [V3_UPGRADE.md](V3_UPGRADE.md).

Audit of the v1 project (generated for ChatGPT "Sites" on Cloudflare) and the fixes shipped in v2.
Severity: **Critical** = the product cannot work on Node.js hosting · **High** = captures fail or data/security at risk ·
**Medium** = wrong behaviour or poor experience · **Low** = polish.

## Why "nothing worked" on Hostinger

v1 was never a Node.js app. It was scaffolded for OpenAI's Sites platform, which runs on
Cloudflare Workers, and it assumed a second server for captures. On Hostinger's Node.js hosting
four things broke at once:

1. `npm start` launched **Wrangler** (Cloudflare's local emulator) on `127.0.0.1`, ignoring Hostinger's `PORT`.
2. The only API route imported `cloudflare:workers`, a module that does not exist in Node → **every API call failed**.
3. Capturing required a **separate** Node 24 API process, a separate worker process, `playwright install --with-deps`
   (root/apt) and a second domain for previews — none of which Hostinger web hosting allows.
4. It had **no login**. Privacy came from the Sites platform; on Hostinger the dashboard would be public.

v2 is a standard Next.js 16 app with the capture engine and worker embedded in the same process,
a Chromium build that runs without root, and password sign-in.

## Findings

### Critical — deployment & security

| # | v1 problem | v2 fix |
|---|---|---|
| C1 | Built with vinext + `@cloudflare/vite-plugin`; `start` ran `wrangler dev`; output was a Worker bundle. | Plain `next build` / `next start`; config exported as an object; standalone-ready (Hostinger forces `output: "standalone"`). Cloudflare, Wrangler, vinext, Sites plugin, D1/Drizzle scaffolding removed. |
| C2 | `app/api/engine/[...path]/route.ts` imported `cloudflare:workers` → module load failure in Node. | Route reads `process.env`; in the default mode it calls the engine directly (no proxy, no second server). |
| C3 | Captures needed a second server (API + worker + preview origin), Node 24, root-installed browser libraries. | **All-in-one mode:** the worker starts from `instrumentation.ts` inside the Next.js process; previews are served by `/preview/…` with a sandbox CSP; Chromium is resolved automatically (Playwright → system → bundled `@sparticuz/chromium` from `node_modules`). Separate-server mode still available via `CAPTURE_API_URL`. |
| C4 | No authentication; relied on OpenAI's private hosting headers. Anyone with the URL could run captures (open proxy), read projects and download exports. | Password sign-in (`ADMIN_PASSWORD`), HMAC-signed HttpOnly cookie (`__Host-`/Secure over HTTPS), login rate limit, session check on every API call, locked screen until a password is configured. |
| C5 | pnpm 11 pinned via `packageManager` + `pnpm-workspace.yaml` (7-day release-age gate, strict build approvals, env-based store path); build tools in devDependencies. Hostinger auto-detects the lockfile → unpredictable installs. | npm with `package-lock.json`; build-time tools (TypeScript, types) in `dependencies` so `NODE_ENV=production npm ci && npm run build` works (verified: 176 packages, 25 s install, 16 s build). |

### High — why captures failed or were unsafe

| # | v1 problem | v2 fix |
|---|---|---|
| H1 | **Redirected start URLs always failed.** `example.com → www.example.com` or `http → https` was treated as "outside scope" → "No pages could be captured". Reproduced against the fixture. | The address is resolved first and the final URL becomes the capture root; scope treats `www`/non-`www` and http/https as one site. Covered by the acceptance test (start URL 301-redirects to `www`). |
| H2 | **Network-policy bypass (SSRF).** Redirects were returned to Chromium as a 302, which Chromium follows *by itself*, outside the request interceptor — the redirect target was never validated (confirmed with a Playwright probe). Also broke redirected pages with `ERR_NAME_NOT_RESOLVED`. | Chromium never receives a 3xx: page redirects are re-navigated through the validated fetcher, sub-resources are served from the already-validated final response. Test: an image redirecting to `169.254.169.254` is blocked. |
| H3 | robots.txt answered with 401/403 (common behind Cloudflare/WAFs) was treated as "disallow everything" → every page "Blocked by robots.txt". | RFC 9309: 4xx = no rules; 5xx/unreachable = do not crawl, with a clear error. |
| H4 | Every request used the UA `AiZoneSiteMirror/1.0 (public frontend capture)`; many hosts return 403 to non-browser agents. | Browser-compatible UA that still names the tool; forwards the browser's `Accept`/`Accept-Language`. |
| H5 | Include filters were applied to navigation, so the start page itself was blocked (e.g. include `/services*` → nothing found). | Filters only decide which discovered links are queued; the start page is always scanned. |
| H6 | Static files on "action" paths were blocked (`cart.min.js`, `account.css`, `login.css`) → broken WooCommerce/membership styling. | Action-route blocking applies to pages, not static assets. |
| H7 | Sites with a `<meta>` CSP broke capture (style injection refused). | Capture contexts use `bypassCSP`. |
| H8 | One failed screenshot/diff at the end (size mismatch, timeout) failed the entire job. | Verification errors are isolated per page/screen size and reported as warnings. |
| H9 | "Ready" was unreachable: an info notice was always added, and forms/scripts/SEO notes counted as problems → every job ended "Ready with warnings"; the "With warnings" filter matched everything. | Issues have severity (error / warning / note). Only errors/warnings mark a job for review. |
| H10 | Dashboard proxy aborted every upstream response after 25 s — **large ZIP downloads were cut off**. | Timeout applies only until headers arrive; bodies stream (remote mode). Embedded mode streams from disk. |
| H11 | ZIP built fully in memory (all assets read at once, up to the 200 MB budget) → out-of-memory kills on shared hosting. | ZIP streamed file by file, files opened lazily, already-compressed formats stored. |
| H12 | Behind a reverse proxy the CSRF check compared the browser Origin with the internal request URL → create/cancel/retry could fail with "Invalid origin". | Origin compared with `Host`/`X-Forwarded-Host` and `Sec-Fetch-Site`; optional `APP_URL` allow-list. |
| H13 | Data stored in `./data` inside the app folder — a redeploy replaces the folder and **deletes every capture**. | Default `DATA_DIR` is `~/sitemirror-data`, outside the app. |
| H14 | Bundled Chromium (new in v2) crashed on the first fallback glyph because its `fonts.conf` points at `/tmp/fonts`. | Fonts config is written to the active extraction folder (+ system fonts + `DATA_DIR/fonts`). V5.4 no longer assumes one mount policy: auto mode tries executable `/tmp` first and persistent `DATA_DIR/.chromium` second. |

### Medium — behaviour & experience

| # | v1 problem | v2 fix |
|---|---|---|
| M1 | Dark mode broken: component tokens switched to dark with the OS while page CSS stayed light → dark dropdowns on a light page. | Token-based design system with complete light and dark themes, system default plus a theme toggle (no flash on load). |
| M2 | `res.json()` on every response → host error pages surfaced as "Unexpected end of JSON input". | Resilient API client with human error messages; expired sessions redirect to sign-in. |
| M3 | Polled every 4 s forever, in background tabs too, downloading every page/asset/issue record of up to 200 projects. | Lightweight summaries for lists, full record only for the open project, adaptive intervals (3 s while running, 15 s idle), paused in hidden tabs. |
| M4 | Progress bar jumped backwards (downloading 70% → validating 85% → building 70%); queued showed 70%. | Monotonic progress from stage + per-stage counters, six-step stage indicator. |
| M5 | Escape anywhere (even inside a dialog or menu) closed the open project. | Removed; dialogs/menus handle Escape themselves. |
| M6 | "Download full source" linked to a missing file (404); Setup screen described Sites/Cloudflare steps. | New **System status** screen: live health checks (Node, database, storage, disk, worker, browser), one-click browser test, environment reference. |
| M7 | Address field required `https://` (browser rejected `example.com`). | Bare domains accepted and normalised. |
| M8 | Sidebar showed a keyboard hint for a shortcut that did not exist. | `N` opens a new capture. |
| M9 | New-capture form kept stale values; unticking all screen sizes silently disabled the buttons. | Form resets each time; clear validation messages; one primary action ("Discover pages" / "Start capture"). |
| M10 | No way to delete, rename or re-run a project. | Delete (with confirmation, removes files), rename, capture again with the same settings. |
| M11 | No URLs: refresh always returned to Overview; Back button did nothing. | Screen, project and tab live in the URL (shareable, back/forward work). |
| M12 | Accordion states: verification always clicked the first `<summary>` → wrong comparisons for the 2nd/3rd. | States store their exact element index. |
| M13 | Cancelled jobs kept showing "Capturing /page…". | Cancel updates status and message atomically. |
| M14 | Duplicate issues for one missing file; issue list was a flat, unsorted wall of text. | De-duplicated; grouped by severity and type with filters and search. |
| M15 | Many text colours at 2.5–3.4:1 contrast (WCAG AA needs 4.5:1); "Inter" font referenced but never loaded. | WCAG-AA token palette; Geist font self-hosted from npm (no build-time downloads). |
| M16 | `docker compose` referenced a missing seccomp file. | Compose file fixed (single container, worker embedded). |
| M17 | Preview iframe and export: iframes/embeds silently vanished. | Replaced with a labelled placeholder and listed in the report. |
| M18 | Redirecting duplicate URLs (e.g. `/old-about → /about/`) were captured twice. | Detected during discovery and excluded with a reason. |

### Low — maintainability

- The whole dashboard was one 34 KB minified line in `app/page.tsx`; now split into typed components (`components/ui`, `components/app`).
- 49 unused UI components and their dependencies (Recharts, Embla, cmdk, Vaul, React Hook Form, Zod, date-fns, Drizzle…) removed; Tailwind replaced by a small hand-written design system (`app/globals.css`).
- Engine source reformatted from single-line minified code into documented modules; ESLint and TypeScript pass with zero warnings.

## New in v2 (beyond fixes)

- One-process Hostinger deployment with automatic Chromium selection and self-diagnostics (`npm run doctor`, System status page).
- Review flow with select-all, sticky action bar and page search; asset filters by type; issues grouped by severity.
- Device-framed live preview (desktop/tablet/mobile), comparison modes (side by side, overlay slider, pixel difference), visual-match score.
- Dark mode, mobile layout with drawer navigation, toasts, skeleton loading, keyboard shortcut, deep links.
- White-label settings in `lib/brand.ts`.
- Sample capture regenerated from a real v2 run, including a live preview.
