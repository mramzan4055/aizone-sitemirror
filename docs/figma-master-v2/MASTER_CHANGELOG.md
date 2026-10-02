# Changelog

## Engine Master v2 — 2026-10-02

Compared with v1, v2 adds or promotes to first-class requirements:

- SMFIG v2 with stable identity, provenance, states, interactions, motion, design tokens, component hints and QA metadata.
- Safe re-import with three-way conflict detection and user-edit preservation.
- Optional authenticated local-only Live Link protocol.
- Full modern Figma Grid track/span/placement model rather than row/column counts only.
- Auto Layout sizing (`HUG`/`FILL`/`FIXED`), min/max constraints, wrapping alignment and overlap/z-order handling.
- Figma component properties including TEXT, BOOLEAN, INSTANCE_SWAP, VARIANT and SLOT.
- Figma Variables modes, aliases, scopes, composed color variables and timing/easing tokens.
- Variable fonts and modern text features including lists, hyperlinks, paragraph controls and text wrapping style.
- Prototype/navigation mapping for safely inferable web links and scroll/navigation behavior.
- CSS Motion -> Figma Motion mapping for supported keyframes/transitions, including custom animation styles where appropriate.
- Better masks/clip-path strategy; simple web masks no longer default to raster-only.
- Video as an optional native Figma video fill when plan/file capabilities allow, with static fallback otherwise.
- First-class design-system output: variables, local styles, component documentation/annotations and developer handoff metadata.
- Stronger security model: bundle limits, MIME sniffing, SVG allow-list, zip-bomb avoidance through a first-party bundle format, loopback pairing, revision checks and malformed-input fuzzing.
- Automatic visual QA/repair loop design and per-subtree fidelity accounting.
- Detailed product UX and capability tiers.
- Explicit v1 starter bug/limitation audit, including invalid `STRETCH` image scale-mode assumption and weak sequential IDs.

### Executable starter-v2 added

- deterministic stable-ID helpers with identity privacy scrubbing;
- semantic SMFIG v2 validator and resource budgets;
- deterministic uncompressed `.smfig` first-party container with SHA-256 asset verification;
- three-way field merge planner for Smart/Strict/Replace update modes;
- CSS custom-variable graph/cycle and repeated-token suggestion helpers;
- fidelity/geometry metric helpers;
- HMAC-authenticated/replay-protected Local Live Link envelope reference;
- Offline and exact-loopback Live Link Figma manifests;
- upgraded Figma adapter starter with the invalid v1 `STRETCH` image mode removed;
- 23 automated unit/policy tests plus static QA script.

### Documentation added

- exhaustive feature backlog;
- current Figma capability matrix;
- v1 code gap audit;
- OSS/license audit v2;
- SMFIG v2 protocol spec;
- safe re-import protocol;
- Local Live Link design;
- components/variables/motion design;
- product UX;
- security threat model;
- implementation roadmap;
- migration from v1;
- QA/acceptance and audit evidence.
