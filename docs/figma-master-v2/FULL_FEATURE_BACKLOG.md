# Full Feature Backlog — Web-to-Figma Parity

This is the feature inventory used to prevent “looks good on simple pages” from being mistaken for complete support.

## 1. Document/screen organization

- Figma page selection/creation
- Sections by route/feature
- frames per viewport/theme/state
- human-readable naming
- stable SiteMirror metadata hidden in plugin data
- import revision/project badge/status
- deterministic ordering
- safe name truncation
- optional Design System section/page

## 2. Geometry and layout

### Box model
- content/padding/border box measurements
- per-side padding/border
- box-sizing
- min/max width/height
- intrinsic sizes
- aspect-ratio

### Flex
- row/column/reverse
- gap/row-gap/column-gap
- wrap/nowrap and vertical wrapping
- justify/align content/items/self
- grow/shrink/basis as observed sizing hints
- absolute-position child inside Auto Layout
- min/max constraints
- spacing modes
- paint/z-order preservation independent of layout order

### Grid
- explicit columns/rows
- `px` -> FIXED
- `fr` -> FLEX
- fit-content-like -> HUG when equivalent
- row/column gaps
- child row/column start/end/span
- auto-flow and auto tracks
- item alignment/positioning
- minmax/intrinsic combinations with validation/fallback
- nested Grid
- subgrid/masonry: warning + fallback until faithfully representable

### Positioning
- static/relative/absolute
- fixed/sticky with captured viewport/scroll-state semantics
- containing blocks
- transforms affecting geometry
- CSS stacking contexts and z-index

## 3. Paints and borders

- solid fills
- transparent fills
- linear/radial/conic gradients
- multiple background layers
- background-size/position/repeat/origin/clip
- opacity
- blend modes
- per-side borders
- per-corner radii
- stroke alignment/weight where Figma permits
- dash/cap/join for vector/stroke sources
- border-image -> fallback/approx diagnostic

## 4. Images/media

- `<img>` and CSS background images
- srcset/currentSrc
- object-fit contain/cover/scale-down
- object-position
- CSS `fill` non-uniform distortion explicitly handled (no fake STRETCH mode)
- image alpha/transparency
- data/blob URL hydration
- same-origin/cross-origin resource capture through SiteMirror's existing capture authority
- image dedupe/hash
- poster/current frame for video
- optional native VideoPaint feature gate
- canvas/WebGL smallest-subtree raster fallback

## 5. SVG/vector

- inline SVG
- hydrated external SVG
- paths/rect/circle/ellipse/line/polyline/polygon/text policy
- gradients/fills/strokes
- viewBox transforms
- clipPath
- masks
- symbol/use after safe hydration
- filter support matrix
- parsed allow-list sanitizer
- external reference stripping
- vector complexity limits

## 6. Effects

- drop shadow
- inner shadow
- layer blur
- background blur
- compatible filters
- opacity/blend
- unsupported filter chain -> approximation/fallback
- modern Figma noise/glass/shader effects only when they accurately represent source semantics; never add decorative effects not present on page

## 7. Transforms/clips/masks

- translate/rotate/scale
- transform-origin
- 2D transform matrix preservation
- skew/3D transforms -> flatten/fallback policy
- overflow clips
- border-radius clipping
- simple clip-path -> vector mask/clip
- alpha/vector/luminance masks when representable

## 8. Typography

- exact Unicode characters
- mixed inline runs
- family/style/weight
- variable-font axes
- font size
- line height
- letter spacing
- text alignment
- paragraph spacing/indent
- lists/list spacing/hanging list
- hyperlinks
- underline/strikethrough
- text case only when source actually applies it
- `white-space`/wrapping semantics
- balance/wrap style where equivalent
- line clamp/truncation/max lines
- text shadows fallback/reporting
- bidirectional/RTL capture and layout verification
- vertical-align/baseline behavior
- missing font/glyph diagnostics
- exact/fallback/substituted font report

## 9. Reusable design system

### Variables
- authored CSS custom properties
- aliases/dependency graph
- modes from real source themes
- colors/numbers/strings/booleans where useful
- scopes: fills/strokes/radius/gap/size/opacity etc.
- composed color + opacity
- timing/easing tokens
- inferred repeated tokens as suggestions only

### Styles
- paint styles
- text styles
- effect styles
- grid styles where appropriate
- variable bindings

### Components
- source component identity
- structural fingerprint fallback
- instances
- component sets
- observed variants
- TEXT properties
- BOOLEAN properties
- INSTANCE_SWAP
- VARIANT
- SLOT and SlotSettings
- preferred swaps/slot content restrictions only with evidence

## 10. Interactions/prototypes

- external URL
- mailto/tel
- internal route navigation
- same-page anchor scroll
- observed overlays/modal open/close
- observed component state changes
- hover/click/press triggers when captured
- scroll target relationships
- no arbitrary JS execution or guessed business logic

## 11. Motion

- CSS transitions captured before freeze
- CSS keyframes
- opacity/translate/scale/rotation first-class mapping
- supported color/effect changes
- duration/delay
- easing/timing
- iteration/direction/fill metadata
- trigger relationship
- reusable custom Figma animation styles for equivalent repeated motion
- explicit static status for unsupported 3D/morph/physics/scripted animation

## 12. Developer handoff

- semantic layer names
- source route/component/path provenance
- optional Dev Mode annotations
- optional dev resources linking back to local/project source locations when safe and useful
- token/component descriptions
- warnings attached to generated sections/layers via plugin metadata/annotations where available

## 13. Update/live workflow

- stable IDs
- idempotent repeated import
- Smart Update
- Strict Sync
- Replace Screen
- conflicts
- preserved designer layers
- source deletes/renames/moves
- local Live Link pairing
- replay protection
- revision queue
- cancellation/rollback

## 14. QA/observability

- browser reference screenshot
- Figma exported screenshot
- pixel/perceptual diff
- geometry drift metrics
- editable text percentage
- raster visible-area percentage
- vector/native classification
- font substitutions
- warnings by unsupported source feature
- import timing by phase
- memory/asset/node count budgets
- deterministic diagnostic bundle for bug reports with private data redaction

## 15. Explicitly target-dependent/experimental

- native `.fig` writer
- remote/team-library reconciliation
- Code Connect integration
- advanced Figma-only shaders/patterns
- automated publication of component libraries

Keep these isolated from the core SMFIG capture truth.
