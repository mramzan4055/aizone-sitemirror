# Architecture v2 — Compiler Model

## Layers

### 1. Capture Truth
Runs in SiteMirror's existing rendered browser context. Observes what the user would see and the source semantics SiteMirror is allowed to know.

### 2. Normalizer
Converts browser-specific objects into deterministic serializable structures, strips unsafe/private data, and hydrates visual assets to bytes.

### 3. SMFIG v2
Target-independent protocol. It contains web truth, provenance, state/motion and optional design hints.

### 4. Design Intelligence
Pure/deterministic passes where possible:
- layout inference;
- token extraction/inference;
- component fingerprinting;
- state/variant grouping;
- capability classification.

These passes cannot mutate observed truth.

### 5. Target Adapter
Figma adapter translates SMFIG + design hints into current Figma APIs. React/Next/Vue or native `.fig` adapters can be added later without changing capture.

### 6. Reconciliation
Matches current target document to stable SMFIG identities and plans safe updates.

### 7. QA
Compares target output back to captured reference. If semantic reconstruction drifts, adapter can roll back to more literal/native absolute layout or a bounded fallback.

## Pass pipeline

```text
CAPTURE
  -> NORMALIZE
  -> VALIDATE
  -> HYDRATE ASSETS
  -> FREEZE SMFIG TRUTH
  -> LAYOUT INFERENCE
  -> CAPABILITY CLASSIFY
  -> FIGMA PREFLIGHT
  -> NATIVE IMPORT (staging)
  -> GEOMETRY CHECK
  -> DESIGN INTELLIGENCE REFACTOR
  -> GEOMETRY/VISUAL CHECK AGAIN
  -> COMMIT
  -> SAVE BASE SNAPSHOT
```

## Failure containment

A failure in component inference must not invalidate the faithful imported layers. A failure in one unsupported subtree must not rasterize the entire page. A corrupt asset must not destroy already existing generated screens.

## Performance strategy

- content-addressed asset dedupe;
- shared font index cache;
- chunk/batch node construction;
- bounded concurrent asset decode;
- no repeated full-tree scans when indexes can be built once;
- incremental re-import by changed stable IDs/hashes;
- cancellation checks between phases/batches;
- avoid base64 for large production bundles where typed bytes can be transferred;
- maintain a screen/node ID index in Figma plugin data or a compact page manifest.

## Compatibility

`format + version` are protocol compatibility gates. Additive fields within v2 must have documented unknown-field behavior. Breaking semantics require v3 rather than silently changing v2 meaning.
