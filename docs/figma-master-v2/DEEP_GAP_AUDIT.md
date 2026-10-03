# SiteMirror Figma Engine v2 — Deep Gap Audit

**Snapshot:** 2026-10-02  
**Scope:** v1 kit + uploaded OSS references + current Figma Plugin API.

## Executive finding

V1 proved the correct high-level direction, but it is not yet a production design reconstruction engine. The largest risk is not “missing one more CSS property”; it is the absence of identity, update semantics, complete paint/text semantics, and an evidence-driven fidelity loop.

The v2 architecture therefore promotes the following from optional improvements to release gates.

## P0 — mandatory before production

| Gap in v1 | Why it is dangerous | v2 requirement |
|---|---|---|
| Sequential capture IDs | Re-capture changes IDs; updates cannot safely match layers | Deterministic screen + node IDs and source provenance |
| No three-way re-import | A second import can overwrite designer edits | Smart Update / Strict Sync / Replace Screen with base fingerprints |
| Generic style blob | Hard to validate, diff, bind variables, or map paints | Typed geometry/layout/paint/text/effect/mask/media structures |
| Basic flex/grid inference | Modern CSS Grid semantics are lost | Track types/sizes, auto tracks, spans, placement, alignment, sizing, wrapping |
| `object-fit: fill -> STRETCH` assumption | Figma ImagePaint has no `STRETCH` scale mode | Correct FIT/FILL/CROP/TILE mapping + explicit non-uniform fallback policy |
| Text mostly one style | Lists, links, paragraphs, mixed fonts/weights, variable fonts lost | Rich ranges, hyperlinks, list metadata, paragraph fields, variable axes |
| No complete paint model | Gradients/background layers/effects disappear | Ordered paints, gradients, image transforms, shadows/blurs, blend/opacity |
| Weak clipping/mask model | clip-path/mask often degrades to raster | Clip + vector/alpha/luminance mask attempts before fallback |
| No token graph | CSS custom properties become flat values | Raw variable dependency graph + aliases + modes + inferred repeated tokens |
| No component system | Repeated UI becomes duplicated frames | Components, component sets, variants, TEXT/BOOLEAN/INSTANCE_SWAP/SLOT properties |
| No interaction model | Links/navigation/state behavior lost | Explicit safe interaction graph; no invented business logic |
| Animations frozen only | Motion semantics discarded | Capture transitions/keyframes before freeze; supported Figma Motion mapping |
| No visual QA after import | Silent drift can ship | Browser reference + Figma export diff + bounded repair/rollback |
| Plugin accepts large raw JSON without strong budget model | Memory/DoS risk | Preflight limits, bundle quotas, depth/node/asset caps, streaming/chunk plan |

## P1 — required for a professional plugin

1. **Layer organization** — Sections per route/theme/viewport, predictable names, page grouping, source metadata and relaunch data.
2. **Font preflight** — distinguish exact font, variable-axis approximation, fallback, and missing glyphs.
3. **Responsive sizing** — map fixed/hug/fill/min/max instead of forcing every measured rectangle.
4. **Stacking context** — preserve paint order and CSS stacking contexts independently from inferred layout.
5. **Pseudo-elements** — `::before` and `::after` must be captured as visual children when painted.
6. **Shadow DOM / same-origin iframe** — recurse when accessible, explicitly mark inaccessible boundaries.
7. **Sticky/fixed** — save viewport/scroll-state semantics; do not treat everything as plain absolute content.
8. **Forms** — map visual controls and states, never capture secrets or typed passwords.
9. **Accessibility/semantics** — carry role/name/tag/landmark hints for layer naming and developer handoff without leaking private values.
10. **Deterministic export** — same capture truth should produce the same SMFIG bundle bytes except intentionally variable metadata.

## P2 — high-value advanced capability

- optional local Live Link;
- source-to-Figma selection linking;
- Dev Mode annotations/dev resources;
- design-system documentation pages;
- CSS animation -> reusable Figma custom animation styles;
- video fills where supported and licensed by the user's Figma plan/file;
- framework component hints when SiteMirror owns AST/source-map context;
- native `.fig` writer as an isolated experimental adapter only.

## Things we must **not** do

- Do not generate components before visual fidelity is verified.
- Do not infer hover/disabled/selected states that were never observed.
- Do not map arbitrary JavaScript logic into prototypes.
- Do not silently discard unsupported CSS.
- Do not let a token/component “cleanup” alter the captured appearance.
- Do not make the default plugin contact SiteMirror cloud, a converter API, analytics, fonts CDN, or any third-party service.
- Do not make native `.fig` writing the primary supported path.

## V1 implementation defects/limitations found

1. `objectFitMode('fill')` returned `STRETCH`; current Figma ImagePaint scale modes are `FILL`, `FIT`, `CROP`, and `TILE`.
2. IDs such as `sm_1` are order-dependent and unusable for safe re-import.
3. Text `textAutoResize = 'NONE'` is applied broadly, losing intrinsic sizing behavior.
4. Mixed runs only cover a small subset of text attributes.
5. Grid only models counts/gaps rather than tracks, spans and child placement.
6. SVG sanitization is regex-based; production needs parsed allow-list sanitization and resource stripping.
7. No gradient/effect/filter/mask/clip-path reconstruction.
8. No variable/style/component/variant/slot creation.
9. No state/interactions/motion protocol.
10. No conflict-aware re-import.
11. No Figma-rendered reference diff.
12. No large-document chunking/cancellation/recovery protocol.

## Release recommendation

Treat v1 as a clean-room proof/starter only. Build v2 in the order defined in `IMPLEMENTATION_ROADMAP.md`, with fidelity and re-import gates before design intelligence and Live Link.
