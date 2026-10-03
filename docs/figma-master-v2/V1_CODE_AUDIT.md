# V1 Code Audit

## What v1 got right

- clean separation between browser capture, asset hydration, neutral IR and plugin import;
- no required model/API key;
- offline Figma manifest option;
- embedded image bytes and SVG path;
- geometry-aware Auto Layout rollback concept;
- dependency-light tests;
- explicit warning/fallback direction.

## What must be replaced rather than incrementally patched

### Identity
`sm_1`, `sm_2`, ... IDs are capture-order identifiers. Replace with deterministic identities computed from source identity + route/state context. Keep an ephemeral traversal ID only for debugging.

### Schema
The v1 permissive schema cannot safely support diff/re-import or capability accounting. Replace it with typed SMFIG v2 sections and explicit feature statuses.

### Images
Remove `STRETCH`. Figma has no direct non-uniform ImagePaint stretch mode. For `object-fit: fill`, the adapter must either reconstruct as a vector/shape where possible, rasterize the already-rendered element in Pixel First mode, or document an approximation.

### Text
Do not default every text layer to fixed-box semantics. Derive Figma width/height behavior from measured line wrapping and source sizing. Capture and apply rich ranges, links, list and paragraph metadata.

### Grid
Counts/gaps are insufficient. Capture resolved and authored tracks if possible, item start/end/span, auto-flow, align/justify, min/max, intrinsic behavior and paint order.

### Sanitization
Regex removal is not a production sanitizer. Parse SVG/XML into an allow-list representation, reject scripts/event attributes/external network references, and cap path/node/data sizes.

### Import architecture
Large imports need phases, progress, cancellation, deterministic retry and cleanup of partially created content. The adapter should create a staging Section/Frame, validate, then commit/move into final organization.

## Retain from v1

The v1 test utilities and geometry validation ideas are worth retaining after adapting them to SMFIG v2. v1 itself must remain archived as a reference and not be silently edited into an incompatible format.
