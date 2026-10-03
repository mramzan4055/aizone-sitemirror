# V4 Enterprise fidelity upgrade

## Why this release exists

The V3 field capture of `https://proaizone.com/` completed all 20 selected pages with zero
failed pages and zero failed assets, but the report still showed 23 warnings and 81 notes.
That exposed an important product lesson: **network success is not the same as visual or
functional fidelity**.

The field report highlighted four concrete patterns:

1. A Next.js layout chunk timed out during capture.
2. Every mobile page was reported as missing one repeated text block.
3. Google/Meta Ads and AI Solutions had the largest mobile pixel differences.
4. V3 safe mode removed original executable scripts on every page, while the report warned
   that advanced sliders/galleries/sticky headers/modals still required review.

## Root-cause audit

### 1. False mobile missing-text warnings

V3 saved `page.text` only from the first capture viewport (normally desktop), then compared
that desktop text against desktop, tablet and mobile exports. Responsive content legitimately
hidden on mobile therefore looked “missing”.

**V4 fix:** `textByViewport` is captured for every source viewport, and verification compares
mobile→mobile, tablet→tablet and desktop→desktop. The per-viewport source text remains internal
and is not exposed through the dashboard API or export manifest.

### 2. Heroes captured mid-animation

V3 scrolled correctly, but after returning to the top it waited only ~320 ms. Framer Motion,
GSAP, React hydration and delayed hero effects can still be changing opacity/transform/style at
that moment. Serialising the DOM then can freeze an early animation state into the export.

**V4 fix:** configurable dynamic settling (Balanced 900 ms, Detailed 1500 ms), two final
animation frames, common AOS/Elementor reveal-state materialisation, and eager media loading.

### 3. Safe-script policy traded behaviour for isolation

V3's default safe snapshot intentionally removed executable source JavaScript. That is good for
isolation, but modern websites often use JavaScript not only for business logic but also for
initial hero rendering, sliders, menus and animation state.

**V4 fix:** a new **Adaptive fidelity** default keeps localisable first-party rendering/bootstrap
scripts and inline bootstrap code, removes obvious trackers/third-party executable scripts, and
retains strict `connect-src 'none'` / `form-action 'none'` controls. Static page links are forced
to hard local navigation so framework routers do not escape to the live server for RSC/API data.
Safe and Preserve modes remain available.

### 4. Hero video / large media ceiling

The old network path capped individual resources around 10 MB. A normal hero MP4 can exceed
that, causing the browser to render an incomplete/empty media area even when the rest of the
page succeeds.

**V4 fix:** media-aware guarded resource ceilings (up to 64 MB per item, still bounded by the
project asset budget), HTTP Range forwarding for browser playback, and an explicit rule that
206 partial responses are never mistaken for the complete exported media file. The rewriter
later downloads the full referenced media asset.

### 5. One transient chunk failure could hurt rendering

V3 treated a request timeout as a single failed request. Modern Next/Vite pages can be sensitive
to one layout/runtime chunk missing.

**V4 fix:** one controlled retry for transient timeout/reset failures with a longer second
window, plus reuse of already-downloaded assets across viewport passes.

### 6. Animated pixels distorted “visual match”

A playing video or canvas/WebGL animation changes between two screenshots even when the clone is
correct. That can dominate a simple pixel score.

**V4 fix:** video/canvas regions are masked in pixel comparison but verified independently via
source/export media counts, hero media coverage and structural metrics. If the video/canvas is
actually absent in the export, the structure check still raises a warning.

### 7. Pixel-only verification missed lower-page omissions

Viewport screenshots focus on the top of the page. A lower late-rendered section could be
missing without strongly affecting the top screenshot.

**V4 fix:** each viewport records full-document height and visible media/section counts. The
export is warned if page height collapses materially, media coverage drops, or hero media is
missing.

### 8. SEO notes looked like capture failures

The V3 report emitted canonical + JSON-LD notes per page because those tags still pointed to the
source domain. They did not mean the UI capture failed, but they made the report noisy and a
customer could accidentally publish source-domain canonical data.

**V4 fix:** default `seoMode=neutralize` removes source-domain canonical/hreflang/JSON-LD and
source URL social assertions until the destination domain is known. Social preview images are
localised. Advanced mode can keep source SEO metadata when explicitly required.


### 9. Lazy `<source>` could silently break hero video

A generic lazy-source path treated `<source data-src=...>` like responsive image data. That is
correct inside `<picture>`, but a `<video><source>` or `<audio><source>` needs `src`, not `srcset`.
The result can be a perfectly healthy page capture with an empty hero-media area.

**V4 fix:** source handling is context-aware in both browser materialisation and HTML rewriting:
`<picture>` sources resolve to `srcset`, while video/audio sources resolve to `src`. Lazy video
posters are materialised too. Direct `<video>`/`<audio>` media is localised; third-party iframe
embeds remain an explicit boundary and are reported rather than silently presented as functional.

## New quality presets

| Preset | Viewports | Script mode | Dynamic settle | Default intent |
|---|---|---|---:|---|
| Fast | Desktop | Safe | 400 ms | Quick inspection |
| Balanced | Desktop + Mobile | Adaptive | 900 ms | Normal customer capture |
| Detailed | Desktop + Tablet + Mobile | Adaptive | 1500 ms | Delivery/QA for complex sites |

Detailed also raises the recommended asset/time budgets in the UI.

## Expected effect on the V3 field report

A fresh V4 capture should no longer report the repeated mobile footer/tagline as missing merely
because it is desktop-only. Default SEO canonical/JSON-LD notes should disappear because source
SEO assertions are neutralised. Script handling should appear as one capture-level informational
note rather than 20 repeated notes. Moving hero video/canvas content should no longer inflate the
pixel mismatch by itself; actual missing hero media should instead be reported as a structural
media warning.

These are engine-level fixes. Exact improvement percentages require re-running the same site
through V4 in a real Chromium environment and comparing the new report.

## Remaining boundaries

- Backend forms, login, checkout, search and API-driven application state are not cloned.
- DRM/protected/streaming video can require the original service or a licensed local asset.
- Cross-origin iframe services (for example hosted video/map widgets) cannot be made truly offline without the provider runtime; they remain explicitly reported/replaced rather than silently treated as functional.
- Some framework code-splitting/runtime APIs can still depend on original server routes.
- Canvas/WebGL can be visually verified but truly interactive 3D applications may require
  project-specific runtime reconstruction.
- Destination-domain SEO schema should be regenerated before publishing.

The product should communicate these as explicit scope boundaries, not silently present them as
successful static functionality.
