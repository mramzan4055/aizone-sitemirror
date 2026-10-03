# Migration from v1 to Engine Master v2

Do not mutate stored v1 exports in place. Treat v1 and v2 as different protocol versions.

## Migration strategy

1. Keep v1 importer available only for existing debug fixtures if needed.
2. New SiteMirror captures emit v2 only after the v2 validator/stable-ID pipeline is integrated.
3. If a v1 project must be reopened, re-capture it from SiteMirror to obtain stable v2 identities rather than converting sequential v1 node IDs into fake stable IDs.
4. Do not claim re-import continuity between a v1-generated Figma file and v2 unless a one-time migration matcher has explicitly linked old layers to new stable IDs and the user accepts the mapping.

## Mapping changes

| v1 | v2 |
|---|---|
| sequential `id` | deterministic `captureId` |
| generic rect/style/layout | typed geometry/layout/paints/effects/text/etc. |
| asset base64-centric debug representation | content-addressed bundle asset table/bytes |
| import-only | import + three-way re-import contract |
| basic Flex/Grid | current Auto Layout/Grid semantics + geometry validation |
| basic text | rich text/variable fonts/list/link/paragraph model |
| docs-only components/tokens | explicit design-intelligence passes and current Figma properties/Slots/Variables |
| frozen animations | captured motion truth + optional Motion adapter |
| offline plugin | offline default + optional separate paired loopback Live Link profile |

## V1 Figma files

Never silently overwrite a v1-generated file in Smart Update mode because it lacks a trustworthy base snapshot and stable identities. Offer:
- fresh v2 import beside old screens; or
- explicit one-time migration with match confidence/report and backup/duplicate recommendation.
