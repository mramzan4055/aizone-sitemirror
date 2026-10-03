# V5 Figma-specific limitations / open gates

- Current source includes the production-candidate offline adapter, but this build environment cannot execute Figma Desktop/Web; runtime gate C in `QA_V5.md` is therefore open.
- CSS/JS animation semantics are not automatically claimed as equivalent Figma Motion. Safe metadata is preserved; Motion remains conservative until golden-corpus runtime validation.
- Complex filters, perspective/3D transforms, unusual masks/blend effects and third-party embedded application state use the smallest safe editable approximation or bounded raster fallback. Live embedded application state itself is not recreated; diagnostics expose the fallback/approximation.
- Video is represented by editable container + poster/current-frame fallback and source metadata; an imported Figma design is not a clone of the website video runtime.
- V5 now includes a bounded smallest-subtree raster fallback for unsupported complex filters/3D/iframe surfaces and dynamic-media fallbacks. It is intentionally selective: if a fallback screenshot cannot be produced within safety/time/asset budgets, the node remains an explicit approximation warning rather than silently disappearing.
- Component/variable design intelligence is evidence-based inference. Suggested is the default because repeated DOM shape does not always mean authorial component intent.

---

# Known limitations

Be upfront with clients about these — they are inherent to capturing a live website's frontend.

**What a capture is**
- A snapshot of the public, rendered frontend. It never contains PHP, WordPress themes/plugins, databases, private files or anything behind a login.
- Forms, search, carts, checkout, booking, comments and other server features are disabled in the export and need a backend after delivery.
- Only capture websites you own or have written permission to copy.

**Fidelity**
- The saved HTML comes from the first selected screen size. Sites that serve a completely different mobile DOM may need manual responsive fixes.
- Safe mode replaces scripts with small local helpers for ARIA menus/toggles, tabs, `<details>` accordions and `data-sitemirror-slider` sliders. Custom sliders, galleries, maps, video players, canvas/WebGL and single-page-app routing can still need manual work (or try the advanced external-script mode). Scroll-triggered/lazy animations are activated before export and their CSS is preserved.
- Iframes (YouTube, Maps, booking widgets) are replaced with a labelled placeholder and listed in the report.
- Comparisons cover the first screen of each page plus up to three interaction states per page and size. They are diagnostics, not a full functional test. Time-based content (clocks, rotating banners, cookie banners) is not masked.
- Fonts that are not downloaded by the page fall back to fonts available on the server. For Urdu, Arabic or CJK screenshots, add fonts to `DATA_DIR/fonts`.

**Crawling**
- Up to 200 pages and depth 5 per job. Discovery checks common sitemap locations plus robots.txt sitemap entries (bounded to 12 sitemap documents). Tracking-only query parameters are de-duplicated; meaningful query variants remain separate. Canonical tags are not used to merge pages.
- robots.txt is respected. Hosts that answer robots.txt with a 5xx error or are unreachable are treated as "do not crawl" (RFC 9309).
- Sites protected by bot challenges (Cloudflare "checking your browser", CAPTCHAs) cannot be captured; SiteMirror will not try to bypass them.

**Hosting**
- On shared Node.js hosting Chromium runs without the OS sandbox. The network policy still applies to every request, but for capturing untrusted sites at scale a VPS or container is the safer home.
- One capture runs at a time per worker; up to five can wait in the queue (configurable).
- Captures are kept until you delete them. There is no automatic retention/cleanup yet.
- Single workspace password; no per-user accounts or roles yet.
