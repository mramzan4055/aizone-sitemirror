# Captured frontend

Source: http://fixture.test:40691/
Captured: 2026-09-23T11:57:39.784Z with AiZone SiteMirror

## Run it locally
Serve this folder over HTTP (double-clicking the HTML files will not load assets correctly):

    npx serve .            # or: python3 -m http.server 8080

## What is inside
- `index.html` and one folder per captured page
- `assets/` — localised CSS, images, fonts and (in preserve mode) scripts
- `capture-report.json` — every warning, unsupported feature and visual comparison
- `capture-manifest.json` — source URL → local path for every page and asset

## Before you publish
This is a public frontend snapshot, not the original backend or WordPress source.
Forms, logins, search, checkout and remote APIs need a backend. Each page carries a
Content-Security-Policy meta tag that blocks outbound requests and form posts; remove or
edit it once you connect real services. Update canonical URLs, structured data and
licences for fonts/images before going live.
