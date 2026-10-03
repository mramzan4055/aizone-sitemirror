# SiteMirror V5 Figma Engine — implementation audit

## Source-of-truth decision

V5 follows the supplied `GIVE_THIS_TO_SITEMIRROR_CHAT.txt` and `SITEMIRROR_FIGMA_ENGINE_MASTER_V2.md`: it does **not** introduce a second crawler, converter service or hosted Figma runtime. Existing SiteMirror Chromium capture remains web truth. A new compiler reads that already-rendered truth and produces SMFIG v2, then the offline Figma adapter reconstructs the design.

The original master pack, including starter-v2, is retained verbatim under `docs/figma-master-v2/` for drift audits.

## Integrated pipeline

1. SiteMirror discovery/review selects public pages.
2. Existing Chromium capture resolves hydration, lazy media, fonts, animations and responsive states.
3. `capture-service/src/figma/truth.mjs` records viewport/state-specific design truth from the same live Playwright page.
4. Stable screen/node IDs are derived from inherited Figma project lineage + canonical route + viewport/theme/state + semantic DOM identity.
5. `compiler.mjs` normalizes tokens, typography, responsive groups, component candidates, observed variants, local assets and QA reference screenshots.
6. The deterministic `SMFIG2\0\0` bundle stores canonical JSON plus content-addressed local assets.
7. The normal capture still completes its frontend verification/package path. Figma compilation failure is isolated and reported rather than breaking `frontend.zip`.
8. The offline Figma plugin validates budgets/protocol, streams assets in bounded acknowledged chunks, creates editable nodes and design-system primitives, and stores Smart Re-import baselines.

## Design truth coverage

Captured node truth includes measured geometry, stacking, flex/grid web properties, Figma layout hints, sizing/min/max, backgrounds/gradients/images, borders/radii, parsed common box shadows, opacity/clipping, rich text runs, media, states, interactions, motion metadata and QA classification. Open Shadow DOM is already materialized by V4 before capture.

Grid includes template tracks, `minmax`/auto-flow hints, child row/column start/end, self-alignment and spans where Figma can express them. Hug/Fill/Fixed sizing is inferred from rendered flex/grid behavior. Complex filters, perspective/3D, iframe surfaces and related unsupported visual subtrees can receive a bounded smallest-subtree local raster fallback; otherwise they remain explicitly classified instead of being silently omitted.

## Dynamic media

`<video>` keeps source/poster metadata. If there is no poster, V5 captures the currently rendered video element as a local PNG fallback. Canvas can provide a bounded local PNG fallback. The Figma adapter uses those local assets so video/WebGL heroes do not become blank layers while retaining media metadata for future adapters.

## Design intelligence

- **Variables:** authored CSS custom properties build a reference graph; cycles are reported. Theme/responsive evidence can become Figma collection modes with per-mode values; exact compatible `var(--token)` references can become Figma aliases. `CSS_ONLY` disables inferred literals and `OFF` disables token output.
- **Typography:** repeated rendered type signatures become text-style candidates.
- **Components:** repeated structural hashes produce confidence-ranked groups. Repeated text slots with differing content can become editable TEXT component properties. Suggested mode is conservative; Aggressive lowers the adapter threshold; Off emits none.
- **Variants:** captured non-default interaction states are compared against the same route/viewport default and variant candidates point to the actual changed subtree, not merely the whole state screen.
- **Slots:** differing child structures in repeated components create slot candidates. The adapter uses current Figma SLOT component properties only when the runtime accepts them.
- **Responsive:** same route/theme captures are grouped across viewports while each screen remains independently editable.

## Smart Re-import

A recapture created through **Capture again** inherits the same Figma `projectId` and increments `captureRevision`. Therefore screen/node IDs remain stable when the source identity remains stable.

The importer stores two baselines per managed node:

- `sitemirrorBaseSource` — normalized source-managed values from the last accepted revision;
- `sitemirrorBaseFigma` — actual Figma values immediately after the last accepted source update.

For each managed field group (geometry, text, appearance, layout, name):

- source changed + designer unchanged -> apply source;
- source unchanged + designer changed -> preserve designer;
- both changed -> preserve designer and report conflict in Smart mode;
- Strict Sync -> source wins;
- new nodes are created; a stable-ID node that changes parent is re-parented rather than duplicated; source-deleted nodes are removed only when the designer copy still matches its accepted baseline, otherwise Smart mode preserves the designer-edited layer and records a deletion conflict; Strict Sync can remove missing managed children;
- importing the same unchanged revision is designed to be idempotent.

## Figma adapter

The first-party plugin reconstructs frames/text/SVG/images, Auto Layout and supported Grid, variable fonts, CSS variables/modes/aliases, text styles, component masters, editable TEXT properties, observed-state variants, Slot properties, safe internal navigation and safe external URL actions. Screen copies remain fidelity-first; generated design-system masters live in a separate SiteMirror Design System section.

Design-system output is revision-aware. Re-importing the same revision reuses its existing
design-system section rather than duplicating masters. A new source revision gets its own
revision-labelled generated design-system section so the prior revision is retained as audit/history;
Replace Project removes the managed project and its managed design-system sections.

Figma is the authority for the plugin ID. The repository manifest therefore ships with a
placeholder. When `FIGMA_PLUGIN_ID` is configured, the capture compiler injects that assigned ID
into the generated `figma-plugin-offline.zip`; the import report records whether one-time plugin
registration is still required.

Motion is conservative. Website CSS/JS motion metadata is preserved on managed nodes. Native Figma Motion/custom animation conversion must pass the runtime/golden-corpus gate before broader automatic mapping is enabled.

## Fidelity / QA

The SMFIG bundle contains the V4 source-vs-export metrics and local source reference screenshots for the corresponding screen/state when available. Unsupported complex visual subtrees can be represented by local raster fallback assets while retaining source metadata and QA classification. The offline UI verifies every bundled asset SHA-256 before streaming it to the sandbox. Figma-side runtime PNG comparison is intentionally marked `NOT_EXECUTED_IN_BUILD_ENV` until run inside Figma.

## Backward compatibility

The V4 route rewriting, preview isolation, asset localization, SEO handling, capture reports and frontend ZIP are unchanged in intent. Figma is an additive artifact group in the project Downloads tab. Old projects without `figma` data remain valid because all client-side Figma fields are optional.
