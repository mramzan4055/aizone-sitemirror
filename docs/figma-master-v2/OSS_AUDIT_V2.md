# OSS / Reference Audit v2

**Audited inputs:** the archives/CRX supplied by the user.  
**Rule:** architecture ideas may be clean-room reimplemented; code reuse requires file-level provenance and a compatible license.

## Comparison

| Reference | Direction / architecture | What is worth learning | Important gaps/risks | SiteMirror policy |
|---|---|---|---|---|
| `html-to-figma-claude...` | Browser capture -> versioned IR -> host asset hydration -> offline Figma plugin | Best uploaded reference for measured DOM/computed styles, rich CSS capture, inline styled text, gradients/shadows, images/object-fit, SVG, shadow DOM/same-origin iframe/pseudo-elements, and geometry-verified Auto Layout rollback | Uploaded package says MIT but no root license file was found; README itself lists flatten/fallback areas; components were roadmap rather than complete system | **Clean-room architecture reference; do not copy source until license provenance is resolved** |
| Builder.io `figma-html` | DOM/HTML to Figma; older plugin/ecosystem | Historical conversion patterns and Figma node construction | Uploaded repo has analytics/ecosystem dependencies; project README says it moved to Builder's Chrome extension; not a good independent runtime base | MIT ideas/reference only; no hosted dependency |
| `html-to-figma-plugin-master` | Chrome extension -> local Express relay -> Figma plugin | Clear separation of capture/relay/plugin and local workflow | Always-on generic relay adds moving parts; weaker than file/offline path for default use | MIT reference; Live Link uses a narrower authenticated loopback protocol instead |
| `HTML-to-Figma-main` | Puppeteer/Express extraction + plugin | Automated extraction/testing concepts | Root LICENSE says MIT while package metadata says ISC; server/puppeteer dependency is unnecessary because SiteMirror already owns a rendered browser capture pipeline | Treat code reuse as blocked until metadata/license is reconciled; reuse no crawler/server architecture |
| `html-to-figma-parser-main` | Puppeteer parser | Simple parsing examples | Package says MIT but no root license file found; uuid/puppeteer not needed for SiteMirror core | Reference only; deterministic first-party IDs instead of random UUIDs |
| Web2UI | Browser extension capture -> RenderPlan -> clipboard/paste | Strong local-first/privacy thinking, conversion contracts, warnings/fallback mindset, deterministic conversion ideas | AGPL-3.0-only; README states clipboard path does not preserve native components, variables, prototypes or Auto Layout semantics | **No code incorporation into closed product without deliberate AGPL/legal decision**; behavior benchmark only |
| `figma2html` | Figma -> responsive HTML/CSS (opposite direction) | Useful for reverse/round-trip fixture ideas: text styling, exported images, responsive width conventions, testing mode | It is not a website-to-Figma engine; cannot be the core | MIT; use only as optional round-trip/reference fixture source |
| OpenPencil 0.15.1 | Open design editor + HTML/CSS -> editable design + native `.fig` read/write | Most valuable uploaded reference for optional native `.fig` adapter, scene graph/container ideas, components/variants, variables, flex/Grid and programmatic design tooling | Large independent editor/runtime; pulling it in wholesale would create huge dependency/product coupling; native `.fig` remains a compatibility-sensitive path | MIT reference. Isolate any future `.fig` adapter behind SMFIG v2; do not make OpenPencil a required runtime |
| Supplied CRX | Proprietary packaged extension / black-box | UX/behavior benchmarking only | No reusable source license established; may include service dependencies/proprietary code | Do not copy source/assets; benchmark behavior only |

## Strongest architectural lesson from the uploaded set

The `html-to-figma-claude...` project demonstrates a critical pattern SiteMirror should preserve: **infer semantic layout only after measuring real browser geometry, then verify Figma's resulting geometry and roll back when it drifts**. v2 generalizes this into a target QA loop instead of trusting CSS-to-Auto-Layout heuristics blindly.

Its README describes support for flex/grid/normal flow, styled inline text, fonts, gradients, multilayer/inset shadows, blur/drop-shadow filters, per-side borders, images/srcset/object-fit, SVG vectors, opacity/blend/overflow, rotation/scale, shadow DOM, same-origin iframes and pseudo-elements. It also explicitly lists difficult cases that may be flattened. SiteMirror v2 improves on that reference by using current native Figma Grid, masks where representable, modern rich text/variable fonts, Variables, components/Slots, interactions, Motion, and safe re-import.

## OpenPencil decision

OpenPencil 0.15.1's uploaded README/package show MIT licensing and packages dedicated to `.fig`, scene graph and DOM/CSS conversion. This proves a native `.fig` adapter is technically feasible, but the SiteMirror business should still keep it **experimental and optional**:

- official Figma Plugin API is the primary supported path;
- SMFIG v2 is the source model;
- native `.fig` writer lives in a separate adapter/package;
- versioned golden fixtures are required;
- no full OpenPencil editor/runtime dependency is required for normal SiteMirror export.

## Licensing decisions

### Safe/usable after normal notice/provenance review
- Builder.io `figma-html`: MIT in uploaded copy.
- `html-to-figma-plugin-master`: MIT in uploaded copy.
- `figma2html`: MIT in uploaded copy.
- OpenPencil 0.15.1: MIT in uploaded copy.

### Resolve before any direct source reuse
- `HTML-to-Figma-main`: root MIT vs package `ISC` mismatch.
- `html-to-figma-claude...`: package metadata MIT but no root license file found in supplied archive.
- `html-to-figma-parser-main`: package metadata MIT but no root license file found in supplied archive.

### Do not merge into a closed proprietary runtime without deliberate legal/business choice
- Web2UI: AGPL-3.0-only.

### Black-box only
- supplied CRX/proprietary extension.

## Final engineering decision

The SiteMirror Engine Master v2 starter in this kit is clean-room and first-party. It intentionally does not import these projects as runtime dependencies. That keeps the engine under SiteMirror's control, avoids hosted/API lock-in, and leaves business freedom around licensing.
