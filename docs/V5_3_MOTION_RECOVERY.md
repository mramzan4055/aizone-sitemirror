# V5.3 Motion and Fidelity Recovery

SiteMirror V5.3 adds a conservative recovery layer for animated marketing/front-end sites. The goal is to keep the exported site useful when the original UI runtime cannot safely be retained, without reintroducing an entire application/hydration bundle.

## Recovery order

1. **Observe the live rendered page first.** Before stripping application runtimes, the capture browser annotates common carousels, active slides, autoplay hints, reveal elements and hover-menu relationships.
2. **Preserve safe local UI behavior where possible.** Adaptive mode may retain tightly recognised UI-library code/initializers when it does not contain application/network/framework signals.
3. **Verify source behavior at runtime.** Local fallback logic does not immediately replace working source interactions. It gives source controls/autoplay/hover behavior a chance to respond.
4. **Take over only when unhealthy.** If a marked interaction remains unchanged, SiteMirror uses a small local fallback instead of leaving the export frozen.

## Covered motion patterns

- Swiper, Slick, Owl Carousel, Splide, Flickity and Bootstrap-like carousels;
- common/custom hero slider markup detected while the real page is still running;
- autoplay hints and active-slide state;
- previous/next controls, pagination/dot state and pointer/touch swipe;
- pause on hover/focus and while the browser tab is hidden;
- AOS and Elementor scroll/reveal states using `IntersectionObserver` recovery;
- source-first hover/mega-menu behavior with a touch-accessible local fallback;
- Adaptive tabs/expanded/dismiss controls when their source handlers fail.

## Retry and recovery layers

V5.3 uses separate recovery layers rather than one unbounded retry loop:

- main-document/intercepted transient requests: up to three attempts;
- page navigation: up to three bounded attempts with backoff for transient failures;
- browser process crashes: handled by the existing persistent Chromium supervisor and durable job requeue/checkpoint path;
- stale bundled Chromium extraction: one clean re-extraction path as before.

This separation avoids repeatedly replaying non-transient failures while still recovering from common network/browser instability.

## Responsive export selection

Every requested viewport keeps its own rendered HTML. Canonical export scoring considers visual/text completeness plus links, buttons, forms, navigation, sliders and reveal structures. The preferred viewport is kept only when it is materially equivalent to the richest captured DOM.

## Deliverables

- `frontend.zip`: clean editable HTML/CSS/frontend assets only; no capture/debug report clutter.
- `figma/figma-package.zip`: SMFIG design bundle, readable JSON, offline Figma plugin, re-import baseline and import report.
- technical reports remain separate downloads for diagnostics.

## Intentional limits

This is pattern-based recovery, not a universal JavaScript emulator. Proprietary canvas/WebGL scenes, application state tied to authenticated/private APIs, DRM media, anti-bot protected resources, or unusual custom animation engines may still require a raster/static fallback or manual adaptation. SiteMirror should report these gaps instead of pretending exact behavior was recovered.
