# Verification results

Executed in the build workspace on 2026-09-22 (UTC).

## Capture acceptance

The actual Playwright engine captured a controlled HTTP fixture, built the export and ZIP, served that export over HTTP, and exercised it in Chromium.

- 3 linked pages captured.
- 9 assets downloaded locally, including local font, CSS import, background SVG and responsive/lazy image variants.
- 1 deliberately missing resource reported.
- 18 source/export viewport and semantic interaction-state comparisons: desktop 1440×900, tablet 768×1024, mobile 390×844.
- 0% differing pixels for these fixture comparisons at threshold 0.15, scale 1. This is a fixture observation only.
- Internal links resolve to exported files.
- Mobile menu open/close, native accordion, ARIA tab selection and explicit local slider controls exercised successfully.
- Form action removed and submit button disabled; zero submissions reached the fixture endpoint.
- ZIP contains captured HTML, assets, manifests, capture report and README.
- Actual acceptance evidence is in public/sample/acceptance-results.json and capture-report.json.

The local browser download endpoint was unavailable. Testing used the Chromium binary supplied by the installed official-registry @sparticuz/chromium package, launched through Playwright. Production uses Playwright's normal Chromium installation. The isolated fixture harness disables Chromium sandboxing because it runs as root in this environment; production default is sandbox enabled.

## API, security and lifecycle tests

Seven automated test groups passed:

1. API authentication, private-target rejection, page-selection transition, cancel/retry, download allowlist, preview origin and sandbox headers.
2. Checkpoints survive reading from a fresh process; cancellation rejects stale writes and retry retains captured pages.
3. Expired worker leases are reclaimed and previous workers cannot overwrite the new lease.
4. Private, reserved, metadata, alternative IPv4 encodings and IPv4-mapped IPv6 targets are blocked.
5. Unsupported schemes, URL credentials, unsafe routes and out-of-scope URLs are rejected.
6. Query variants map to distinct output paths and traversal attempts fail.
7. Redirect destinations are revalidated, loops detected, and response-size limits enforced.

## Dashboard

TypeScript checking passed. The actual managed dashboard was opened in the browser and its desktop layout, empty state, disconnected service messaging and new-capture form were inspected. Source and export screenshots are real fixture artifacts. Mobile captured-site behavior was exercised; a separate mobile dashboard browser session was not available.

## Deployment limits

No external persistent Node/Chromium server or production worker connection was provisioned. The private hosted Site serves the dashboard, setup guide and real fixture example. It cannot start live captures until CAPTURE_API_URL and secret CAPTURE_API_KEY point to a running service. Docker configuration and external public-site capture were not executed. These are explicit remaining deployment/coverage limits, not passed tests.
