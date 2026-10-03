# Figma Capability Matrix — 2026-10-02

This matrix is intentionally pinned to the research date. Re-check Figma Plugin API updates before each release.

| Web / SiteMirror concept | Current Figma target | v2 policy |
|---|---|---|
| Flex row/column | Auto Layout HORIZONTAL/VERTICAL | Native where geometry validates |
| Flex wrap | Auto Layout `layoutWrap=WRAP` | Native; vertical wrapping is supported as of Update 140 (2026-09-30) |
| CSS Grid | Auto Layout `layoutMode=GRID` | Native tracks/placement/spans when representable |
| px grid track | `GridTrackSize {type: FIXED}` | Native |
| `fr` grid track | `GridTrackSize {type: FLEX}` | Native with fractional value |
| fit-content-like track | `HUG` track | Native where semantics match |
| min/max sizing | minWidth/maxWidth/minHeight/maxHeight | Native where allowed |
| intrinsic content sizing | HUG | Infer only after geometry validation |
| grow/fill | FILL | Infer only after geometry validation |
| solid color | SOLID Paint | Native |
| CSS gradients | Gradient Paints | Native for compatible linear/radial/angular/diamond mappings; warn on unsupported interpolation details |
| background image | ImagePaint | Native FIT/FILL/CROP/TILE; no invented STRETCH mode |
| multiple backgrounds | ordered paints where mapping is faithful | Native/approx/fallback per layer |
| box/text shadows | Effects | Native for compatible drop/inner shadow; text effect limitations reported |
| blur/backdrop-like effects | Effects | Native where Figma semantics match; otherwise approximation/fallback |
| border radii | per-corner radius | Native |
| borders | strokes/per-side weights where available | Native; complex border-image falls back |
| overflow hidden | clipsContent / clip/mask | Native |
| CSS masks | VECTOR/ALPHA/LUMINANCE masks when reconstructable | Native before fallback |
| SVG | vector import (`createNodeFromSvg`) | sanitize + native vector; external refs removed/embedded |
| text | TextNode | Native |
| mixed inline styles | range setters | Native with font preloading |
| variable font axes | `variationSettings` | Native as of 2026 update |
| lists | TextNode list fields/ranges | Native |
| hyperlinks | text hyperlinks / prototype link policy | Native where safe |
| paragraph spacing/indent | paragraph fields/ranges | Native |
| balanced/wrap style | `textWrapStyle` | Native where CSS meaning matches |
| text clamping | maxLines/truncation where equivalent | Native/approx with warning |
| CSS variables | Figma Variables | Native for supported types |
| theme variables | Variable Collection modes | Light/Dark/etc. modes |
| aliases | Variable aliases | Preserve dependency graph when possible |
| composed color opacity | composed colors + COLOR_OPACITY scope | Native as of Update 139 |
| easing/timing design tokens | EASING/TIMING variables | Native where reusable |
| repeated elements | Components + Instances | Create only after fidelity pass |
| text/boolean controls | Component properties | Native |
| swapped nested icons/components | INSTANCE_SWAP | Native when candidate is reliable |
| state families | Component Sets / VARIANT | Native for observed state axes |
| freeform child content | SLOT | Native; supported in current API |
| links/navigation | Reactions / hyperlinks | Safe subset only |
| transitions/keyframes | Figma Motion | Map supported transforms/opacity/etc. only |
| reusable motion | Custom animation styles | Native as of Update 140 |
| images | ImagePaint from bytes | Core plugin remains offline |
| video | video fill from bytes | Optional; capability/plan gated, poster fallback |
| design docs | Sections/annotations/dev resources | Optional professional output |
| repeated imports | plugin data + stable source IDs | First-party merge protocol |
| live updates | plugin UI + exact loopback network allowlist | Optional separate profile only |

## Current API changes that materially affect SiteMirror

- **2026-09-30 / Update 140** — custom Motion animation styles and vertical Auto Layout wrapping.
- **2026-09-17 / Update 139** — composed color variables and `COLOR_OPACITY` scope.
- **2026-09-03 / Update 138** — variable font support through variation settings.
- **2026** — Slots and SLOT component properties are available in the Plugin API.
- Native Grid APIs expose track sizing and child placement; do not downgrade all CSS Grid to absolute layouts.

## Capability categories

Each SMFIG node/feature must finish import with one of these statuses:

- `NATIVE_EXACT`
- `NATIVE_WITH_TOLERANCE`
- `APPROXIMATED_WARNED`
- `RASTER_FALLBACK`
- `SKIPPED_NONVISUAL`
- `UNSUPPORTED_ERROR`

The importer must never silently classify a visual feature as success when it was dropped.
