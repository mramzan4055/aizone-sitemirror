# AiZone SiteMirror

A private frontend capture workspace: React/TypeScript dashboard, a Node.js 24 capture API, a durable SQLite queue, a Playwright Chromium worker, and an isolated export preview.

## What works

- Real browser capture, bounded multi-page discovery, sitemap reading, robots.txt restrictions and page selection.
- Local image, srcset, font, stylesheet, CSS import/background and external-script downloads with manifests.
- Shared URL-to-output mapping and local HTML/CSS link rewriting.
- Durable checkpoints, cancellation, failed-work retry and stale worker recovery.
- Separate-origin preview, source/export screenshots, overlay and difference modes, and ZIP/report downloads.
- Responsive dashboard with true empty states. The included **Evergreen Studio** example is explicitly labeled and contains actual fixture results.

## Run the service

Node.js 24+ is required. In three terminals:

```bash
cd capture-service
npm ci
npx playwright install --with-deps chromium
cp .env.example .env
# Edit .env and set a strong random CAPTURE_API_KEY.
npm start
```

```bash
cd capture-service
npm run worker
```

Run the dashboard using the package manager in `package.json` / `pnpm-lock.yaml`. Set server-side `CAPTURE_API_URL` and `CAPTURE_API_KEY` as described in [DEPLOYMENT.md](docs/DEPLOYMENT.md). The hosted dashboard starts disconnected until a reachable capture service is configured. It never simulates captures.


## Verification

```bash
cd capture-service
npm test
npm run test:acceptance
```

The acceptance test starts its own controlled fixture. Only that internal test injects its exact loopback origin into the request policy; production requests cannot enable private-network access. Set `CHROMIUM_EXECUTABLE_PATH` if using an installed system browser. The test creates `test-output` in the working directory.

See [VERIFICATION.md](docs/VERIFICATION.md), [ARCHITECTURE.md](docs/ARCHITECTURE.md), and [LIMITATIONS.md](docs/LIMITATIONS.md).

The export is a public frontend snapshot. It does not contain original server-side source, database records, WordPress themes or private resources. All captures need authorization from the site owner.
