# starter-v2

Dependency-light clean-room reference utilities for the SiteMirror Figma Engine Master v2.

This is **not** the complete production plugin. It exists to make the architecture executable and testable before it is integrated into the real SiteMirror repository.

## Included

- deterministic stable IDs and privacy scrubbing;
- semantic SMFIG v2 validator with resource limits;
- first-party deterministic `.smfig` bundle pack/unpack with SHA-256 asset integrity;
- three-way re-import field planner;
- CSS-variable graph/cycle and repeated-token helpers;
- fidelity metrics helpers;
- authenticated/replay-protected Live Link envelope reference;
- browser DOM stable-source identity helper;
- offline and local-live-link Figma manifests;
- v2 Figma adapter starter with corrected ImagePaint mapping, typed paints, Grid/Auto Layout hints, rich text ranges and stable plugin metadata.

## Run

```bash
npm test
npm run check
```

No `npm install` is required for these local tests.

## Production note

The final Figma plugin should be TypeScript with `strict: true` and current `@figma/plugin-typings`. It must be tested inside Figma; Node syntax/unit tests are not a substitute for runtime acceptance.
