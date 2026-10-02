# SiteMirror v3 — advanced merge audit

This document records the audit of the two supplied SiteMirror variants and the v3 changes made from that comparison. The intended use is public frontend capture of websites the operator owns or has permission to copy.

## Decision: v2 engine as the base, v1 behavior goals retained

The older variant was useful as a reference for the desired local-site feel, but its deployment architecture was tied to Cloudflare/OpenAI Sites and a separate capture service. The newer variant is the stronger technical base because it already has a standard Next.js Node deployment, embedded worker, Playwright/Chromium capture, asset localisation, visual verification, security controls, durable queueing and Hostinger documentation.

v3 therefore keeps the v2 architecture and strengthens the areas that were still weak in real captures: route quality, local navigation, lazy/scroll content, animation preservation, page discovery capacity, framework interactions and the customer-facing capture flow.

## Side-by-side findings

| Area | Variant 1 | Variant 2 | v3 result |
| --- | --- | --- | --- |
| Hosting | Cloudflare/Sites-oriented; second capture service assumptions | One Next.js/Node app with embedded worker | Keep v2 architecture; Node 24 recommended |
| Rendering/extraction | Working baseline capture | Stronger Playwright capture, `srcset`, lazy assets, CSS parsing, visual checks | Keep v2 extraction and extend readiness/lazy handling |
| Page discovery | Crawl-oriented | Sitemap + crawl + robots + redirects | Common sitemap endpoints + robots sitemaps + crawl, review before capture, 50-page default / 200 max |
| Output routes | Hashed folders such as `about--<hash>/index.html` | Same hashed route strategy | Clean folders such as `about/index.html` and `services/web-design/index.html` |
| Direct ZIP navigation | Works because links target concrete HTML files | Works for captured pages but paths are ugly | Clean folders **and** concrete `index.html` hrefs so `file://` double-click navigation still works |
| Uncaptured internal links | Can remain live | Can remain live | Never jump to the source site; route to a local “page not included” screen |
| Preview isolation | Basic | Sandboxed preview | Sandboxed preview + local runtime blocks external anchor navigation in embedded and standalone preview paths |
| Lazy content | Limited fixed scrolling | Better, but still fixed and could miss long pages | Adaptive full-page scrolling, dynamic-height checks, lazy `data-*` promotion, image/font settling |
| Animations | Can be incomplete | Screenshot-stability CSS was injected into the page DOM | No animation-killing CSS is injected into saved HTML; screenshots alone freeze animations |
| UI interactions | Original scripts mostly removed in safe export | Local helper for semantic controls | Adds Bootstrap/Elementor menu/collapse/tab conversion plus common carousel/slider previous/next fallback |
| UI complexity | Different/older dashboard | Feature-rich but many controls | URL → scope → quality → page review as the main path; technical controls stay under Advanced |
| Verification | Basic acceptance | Pixel diff, missing text, overflow, broken links | Retained; link verification understands clean directory routes |
| Security | Major Node/deployment gaps | Strong SSRF/redirect/file/preview protections | Retained; no CAPTCHA/bot-challenge bypass behavior added |

## Important root causes fixed in v3

### 1. Preview sometimes opened the original website

The v2 rewriter converted a link only when its destination had been captured. A same-site link to a page that was not selected remained an absolute source URL, so clicking it could leave the clone.

v3 now distinguishes three destinations:

- captured same-site page → local clean page file;
- same-site page not included in the capture → local `__sitemirror/not-captured/index.html` explanation page;
- genuinely third-party link → remains external in the downloaded project, while the dashboard preview prevents leaving its sandbox.

The original same-site destination is stored only as `data-sitemirror-original-href` for debugging/reporting.

### 2. Hashed “garbage” page URLs

Previous output mapped pages to folders such as `about--71e77a29/index.html`. v3 preserves the source pathname as a readable safe folder hierarchy:

```text
/                         -> index.html
/about/                   -> about/index.html
/services/web-design/     -> services/web-design/index.html
/search?q=design          -> search/__query/q-design/index.html
```

Tracking-only query parameters such as `utm_*`, `gclid` and `fbclid` no longer create duplicate page identities. Meaningful query variants are still separate.

### 3. Late CSS/lazy sections and scroll animations were incomplete

The capture readiness pass now:

1. waits for the page load event;
2. promotes common lazy image/source/background attributes when necessary;
3. waits for web fonts;
4. scrolls through the full dynamic page, watching for height growth and capping infinite-scroll behavior;
5. waits briefly for network idle and pending images;
6. returns to the top and lets animation frames settle before the DOM is saved.

A v2 screenshot-stability rule also injected `animation-duration:0s !important` / disabled transitions into the document before `page.content()` was saved. That could permanently disable animations in the export. v3 removes that document mutation. Playwright’s screenshot option pauses animations only while screenshots are taken.

### 4. Common UI controls lost functionality in safe mode

Safe mode intentionally removes the original executable JavaScript so the result is a predictable offline frontend snapshot. v3 recognizes more framework markup and translates it to local behavior:

- Bootstrap `data-bs-toggle` / legacy `data-toggle` collapse, dropdown, tabs and off-canvas controls;
- Elementor menu toggles and common navbar toggles;
- ARIA tabs/collapses already present in the rendered DOM;
- Bootstrap carousel, Swiper, Slick and Owl-style previous/next controls receive a lightweight local slider fallback when the markup is available;
- forms remain disabled because a static frontend clone does not contain the source backend.

Advanced “Keep external script files” remains available for sites where the operator wants to experiment with more original JavaScript. Inline bootstrap/hydration code and backend/API dependencies can still require manual reconstruction.

## Customer workflow in v3

The normal dialog intentionally exposes only the decisions most customers understand:

1. website URL;
2. optional project name;
3. single page vs multiple pages;
4. capture quality (Fast / Balanced / Detailed);
5. review discovered pages before capture.

Advanced contains screen sizes, max pages, link depth, include/exclude paths, subdomains, crawl speed, script handling, storage budget, time limit and custom viewport dimensions. Page review has search, Select all/Clear selection and individual checkboxes.

Balanced is the default and uses desktop + mobile. The discovery default is 50 pages; the hard maximum is 200. One job is executed at a time by the embedded worker so the browser workload stays bounded on shared Node hosting.

## Output behavior

The generated project is a static frontend snapshot. It can be opened directly from the downloaded ZIP after extraction because links point to concrete files such as `about/index.html`. When hosted on a normal static server, the same folder structure naturally corresponds to clean `/about/`-style routes.

The ZIP also contains the capture report, manifest, verification results and a README. Backend features (forms, checkout, accounts, search APIs, bookings, private content) are intentionally not copied.

## Deployment target

Use Node.js 24 where available (22.17+ is the minimum declared by this build), npm, a persistent `DATA_DIR` outside the application folder, and the embedded worker. On memory-constrained hosting, keep Balanced mode and page review enabled; capture only the pages needed instead of automatically cloning a very large site.

See `HOSTINGER.md` for the deployment flow and `LIMITATIONS.md` for client-facing limitations.

## QA notes for this v3 delivery

The v3 source received dependency-independent validation in the delivery environment:

- every capture-engine `.mjs` source file passes `node --check`;
- the generated local runtime parses as JavaScript;
- all TypeScript/TSX files parse with the TypeScript compiler API;
- acceptance/unit test expectations were extended for clean routes, tracking-query de-duplication, local handling of uncaptured internal links and preservation of animation CSS.

A fresh `npm ci`, full `next build`, and Chromium acceptance run should be executed on the deployment machine/CI after dependencies are installed. The delivery sandbox used for the v3 merge did not have registry access and its Node runtime was 22.16, below the project’s 22.17 minimum, so it would be misleading to claim those dependency/runtime tests were executed for this exact v3 snapshot here.

Recommended release gate after upload:

```bash
node -v
npm ci
npm run typecheck
npm run lint
npm test
npm run test:acceptance
npm run build
npm run doctor
```
