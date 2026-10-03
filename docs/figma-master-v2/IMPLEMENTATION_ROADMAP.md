# Implementation Roadmap

## Phase 0 — Integrate without duplicating SiteMirror

- inspect actual SiteMirror capture/browser/download architecture;
- define adapter boundaries;
- reuse browser sessions, assets, route/state captures and project IDs;
- archive v1 protocol as read-only compatibility/reference.

**Exit:** exact package/file integration map and no parallel crawler.

## Phase 1 — SMFIG v2 + stable identity + security

- typed schema and semantic validator;
- stable screen/node IDs;
- source provenance/privacy filter;
- first-party bundle + integrity checks;
- asset MIME/hash/size limits;
- diagnostics model.

**Exit:** deterministic fixture exports, protocol tests pass.

## Phase 2 — Fidelity capture

- full paint/background/effects/border model;
- rich typography;
- advanced Grid/Flex/positioning/stacking;
- pseudo elements, SVG/masks, responsive states;
- motion declarations captured before freeze;
- smallest-subtree raster fallback with reason codes.

**Exit:** capture corpus has no silent visual omissions.

## Phase 3 — Figma native adapter

- staged import architecture;
- images/SVG/text/paints/effects;
- Grid/Auto Layout sizing/wrapping/min/max;
- exact layer order/clips/masks;
- fonts/variable fonts;
- sections/page organization and metadata;
- visual export/diff loop.

**Exit:** Balanced mode meets calibrated fixture tolerances in actual Figma runtime.

## Phase 4 — Re-import

- base snapshots;
- current document scan;
- Smart/Strict/Replace planners;
- conflict UX;
- transactional apply and rollback.

**Exit:** idempotency + user-edit preservation suite passes.

## Phase 5 — Variables/styles/design system

- CSS custom property graph -> Variables/modes/aliases;
- composed colors;
- inferred-token suggestions;
- local styles + variable bindings;
- naming/collection policy.

**Exit:** token refactor does not change visual diff beyond tolerance.

## Phase 6 — Components/variants/Slots

- source/structural candidate detection;
- component/instance creation;
- TEXT/BOOLEAN/INSTANCE_SWAP/VARIANT/SLOT properties;
- observed state families;
- component QA.

**Exit:** repeated UI is meaningfully reusable without over-componentization.

## Phase 7 — Interactions + Motion

- links/internal routes/anchors;
- observed overlay/state interactions;
- supported CSS animation mapping;
- timing/easing variables;
- reusable custom animation styles.

**Exit:** supported interactions/motion verified manually and in fixture checks; unsupported cases explicitly static.

## Phase 8 — Local Live Link

Only after re-import is stable:
- loopback bridge;
- pair/auth/replay protection;
- revision messages;
- conflict-aware update;
- reconnect/cancel UX.

**Exit:** security suite passes and Offline build remains network-none.

## Phase 9 — Scale, packaging, release

- large document batching;
- cancellation/recovery;
- telemetry only if product later chooses explicit privacy-safe opt-in (not required by engine);
- signed/reproducible builds where applicable;
- full release docs.

## Phase 10 — Experimental adapters

- native `.fig` writer research/adapter;
- React/Next/Vue/design-token emitters from the same SMFIG v2 protocol.

Do not allow experimental adapters to contaminate the core schema with target-specific assumptions.
