# SiteMirror Figma Engine Master v2

Research snapshot: **2026-10-02**

This kit upgrades the v1 SiteMirror Figma Export Engine plan into a production-oriented **design reconstruction compiler**. It is intentionally first-party and local-first: the core engine does not require a paid conversion API, hosted third-party service, API key, or proprietary relay.

## Give this to the SiteMirror implementation chat

Start with:

1. `GIVE_THIS_TO_SITEMIRROR_CHAT.txt`
2. `SITEMIRROR_FIGMA_ENGINE_MASTER_V2.md`

Then keep the supporting docs available to the implementation agent.

## Deep audit docs

- `docs/DEEP_GAP_AUDIT.md` — what v1 is missing and why it matters.
- `docs/FULL_FEATURE_BACKLOG.md` — exhaustive parity checklist so important Figma/web capabilities are not forgotten.
- `docs/FIGMA_CAPABILITY_MATRIX_2026-10-02.md` — current Figma features mapped to SiteMirror output.
- `docs/V1_CODE_AUDIT.md` — concrete v1 code defects/limitations.
- `docs/OSS_AUDIT_V2.md` — licensing/reference decisions from uploaded projects.

## Architecture/spec docs

- `docs/ARCHITECTURE_V2.md`
- `docs/SMFIG_V2_SPEC.md`
- `docs/REIMPORT_MERGE_PROTOCOL.md`
- `docs/REALTIME_LIVE_LINK.md`
- `docs/COMPONENTS_VARIABLES_MOTION.md`
- `docs/PRODUCT_UX.md`
- `docs/SECURITY_THREAT_MODEL.md`
- `docs/IMPLEMENTATION_ROADMAP.md`
- `docs/QA_AND_ACCEPTANCE.md`
- `docs/RESEARCH_SOURCES.md`
- `docs/QA_AUDIT_PASSES.md`

## Core decision

The engine is not simply “HTML -> Figma.” It is:

```text
Rendered SiteMirror project
        -> Capture Truth
        -> SMFIG v2 neutral design protocol
        -> Design Intelligence
        -> Figma Adapter
        -> Visual QA
        -> Re-import / Local Live Link
```

That separation lets SiteMirror later attach React, Next.js, Vue, design-token and experimental native `.fig` adapters to the same truth model.

## Default security profiles

- **Offline Importer:** Figma plugin `networkAccess.allowedDomains = ["none"]`.
- **Live Link Importer:** optional separate/private profile that can talk only to a paired SiteMirror bridge on `127.0.0.1`; no internet or third-party service.

## Starter-v2

`starter-v2/` contains dependency-light clean-room reference code for:
- stable IDs/privacy scrubbing;
- SMFIG validation;
- deterministic first-party bundle + SHA-256 asset integrity;
- three-way merge planning;
- token inference helpers;
- fidelity metrics;
- authenticated/replay-protected Live Link envelopes;
- browser stable-source identity;
- Offline and Live Link manifests;
- an upgraded Figma adapter starter.

At package QA time its Node test suite passed **23/23 tests**, with JavaScript syntax checks passing. See `docs/QA_AUDIT_PASSES.md` for exactly what was and was not tested.

## Important status

This package is a **production implementation master + executable protocol starter**, not a false claim that the complete SiteMirror/Figma product has already been executed inside Figma Desktop. Actual Figma runtime visual/re-import/performance/security acceptance remains mandatory before shipping.
