# SMFIG v2 — SiteMirror Neutral Design Protocol

## Goals

SMFIG is the stable contract between SiteMirror capture and all design/code exporters. It must be deterministic, Figma-independent, safe to validate, suitable for re-import, and rich enough to record web truth separately from design inference.

## Top-level shape

```json
{
  "format": "SITEMIRROR_FIGMA",
  "version": 2,
  "engineVersion": "2.x",
  "projectId": "...",
  "captureRevision": 42,
  "createdAt": "...",
  "environment": {},
  "settings": {},
  "tokens": {},
  "assets": {},
  "screens": [],
  "diagnostics": []
}
```

## Identity invariants

- `projectId` is stable for the SiteMirror project.
- `screen.captureId` is stable for `project + canonical route + viewport + theme + captured state`.
- `node.captureId` is stable across captures while the source identity is semantically the same.
- `contentHash` changes when relevant visual/content truth changes.
- `structuralHash` ignores literal content where useful for repeated-component detection.
- IDs must not depend on traversal order.

Recommended ID strategy:

```text
captureId = prefix + base32/hex(sha256(canonical(sourceIdentity + context))).slice(0, N)
```

Use more than one signal for source identity, in priority order:

1. source AST/framework component ID supplied by SiteMirror;
2. stable app-provided IDs / data attributes that pass privacy filters;
3. DOM semantic path with tag/role/stable sibling key;
4. fallback structural signature.

Never include password values, auth tokens, form secrets, or arbitrary private input text in identity material.

## Node model

Each node separates observed truth from inferred design intent:

```json
{
  "captureId": "node_...",
  "kind": "FRAME",
  "name": "Header",
  "source": {
    "tag": "header",
    "role": "banner",
    "sourceIdentity": "...",
    "sourceLocation": null
  },
  "geometry": {},
  "stacking": {},
  "layout": { "web": {}, "figmaHint": {} },
  "sizing": {},
  "paints": [],
  "borders": {},
  "effects": [],
  "transform": {},
  "clip": {},
  "text": null,
  "media": null,
  "states": [],
  "interactions": [],
  "motion": [],
  "design": {},
  "qa": {},
  "children": []
}
```

## Paint model

Store ordered visual layers. Do not flatten all backgrounds into one color.

Suggested paint kinds:
- `SOLID`
- `LINEAR_GRADIENT`
- `RADIAL_GRADIENT`
- `CONIC_GRADIENT`
- `IMAGE`
- `VIDEO`
- `PATTERN_UNSUPPORTED`

Each paint records source syntax, resolved values, opacity, blend mode, clip/origin/repeat/size/position and optional asset reference.

## Typography

A text node records:
- exact characters;
- base paragraph style;
- runs with UTF-16 offsets compatible with JS/Figma;
- font family/style/weight/stretch/variation axes;
- size, line-height, letter-spacing, decoration, case;
- paragraph spacing/indent;
- list type/options/spacing;
- hyperlink ranges;
- wrap style / white-space behavior;
- measured lines and baseline metrics when obtainable;
- truncation/clamp metadata;
- font provenance and substitution policy.

## Layout

Preserve two representations:

### `layout.web`
Observed/authored web semantics such as display, flex/grid declarations, track definitions, gaps, alignment, item placement, positioning and containing-block information.

### `layout.figmaHint`
An inference candidate such as Auto Layout/Grid/absolute with confidence and geometry-error prediction. The Figma adapter may reject this hint if runtime geometry validation fails.

## Tokens

Store both:
1. raw authored CSS custom-property graph, including aliases and theme values;
2. inferred repeated values with evidence/count/confidence.

An inferred token is never allowed to change resolved visual truth.

## States and interactions

States are observed captures: hover/focus/active/disabled/selected/theme/route/local UI state. Each state includes how it was obtained.

Interactions use explicit actions such as:
- NAVIGATE_ROUTE
- OPEN_URL
- SCROLL_TO
- OPEN_OVERLAY
- CLOSE_OVERLAY
- CHANGE_OBSERVED_VARIANT

Never serialize arbitrary JavaScript for execution in Figma.

## Motion

Record authored transition/keyframe truth before animations are frozen for screenshot capture:
- property;
- keyframes;
- duration/delay;
- timing function;
- iteration/direction/fill;
- trigger/state relationship;
- source declaration.

The adapter separately records whether it mapped, approximated or skipped the motion.

## Re-import metadata

The Figma adapter stores, per managed node:
- project ID;
- screen capture ID;
- node capture ID;
- imported revision;
- base content hash;
- base managed-field snapshot hash;
- fields owned by SiteMirror;
- last import engine version.

This metadata must not be the only copy of old base truth; keep a compact screen-level base manifest for three-way merge.

## First-party `.smfig` bundle

The starter defines an intentionally simple deterministic container:

```text
8 bytes   magic: SMFIG2\0\0
4 bytes   big-endian unsigned header length
N bytes   UTF-8 canonical JSON header
...       raw asset blobs concatenated in sorted asset-id order
```

Header contains the SMFIG document and an asset table with relative offsets, lengths, MIME and SHA-256. No compression is required in the first release. This avoids ZIP parser and zip-bomb dependencies and makes integrity checks simple. Compression can later be versioned as an optional first-party codec/profile without changing the logical protocol.

Limits must be checked before allocation.
