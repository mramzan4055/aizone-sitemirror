# V4 release verification

This file records what was verified in the build environment and what still needs a real
Chromium/dependency run after deployment.

## Field-report targets

The V3 field report was used as the regression target. It captured 20 pages with zero failed
pages/assets, but exposed one transient Next.js chunk timeout, repeated mobile text warnings,
script-removal notes, and the largest visual differences on the Google/Meta Ads and AI Solutions
service pages. V4 addresses those engine-level causes rather than hiding the report messages.

## Static release checks performed

- All capture-service source/test `.mjs` files parse with `node --check`.
- All project JSON files parse successfully.
- All TypeScript/TSX files parse successfully using TypeScript `transpileModule` (syntax-level
  verification independent of installed project dependencies).
- Root and capture-service package metadata are versioned `4.0.0`.
- Release archive excludes `node_modules`, `.next`, test output, runtime data and temporary files.
- Regression assertions check for per-viewport text capture, dynamic video/canvas screenshot masks,
  context-aware lazy `<source>` handling, Adaptive Fidelity UI controls and SEO-mode controls.

## Runtime acceptance still required

The build container currently provides Node `22.16.0`, while this project intentionally requires
Node `22.17+` for the built-in SQLite path. Project dependencies are not installed in this release
workspace and package installation could not complete in the environment. Therefore `next build`,
Playwright Chromium acceptance, and the end-to-end capture suite are **not claimed as passed here**.

For deployment QA use Node 24, install dependencies, install Chromium, then run:

```bash
npm ci
npm run browser:install
npm run typecheck
npm run build
npm test
npm run test:acceptance
npm run doctor
```

Then re-run the same `proaizone.com` capture in **Detailed + Adaptive Fidelity** and compare the new
capture report with the V3 field report. The most important regression checks are:

1. no repeated false mobile-only missing-text warning;
2. hero/media structure present on Google/Meta Ads and AI Solutions;
3. no missing first-party Next.js layout/runtime chunk after retry;
4. no per-page canonical/JSON-LD noise in default neutralized SEO mode;
5. video/canvas motion does not inflate pixel-difference by itself;
6. any truly missing hero/media is raised as a structural media warning.
