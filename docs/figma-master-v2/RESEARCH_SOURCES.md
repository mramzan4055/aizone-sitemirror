# Research Sources — authoritative/current references

Snapshot: 2026-10-02

Prefer these official Figma sources when implementing; re-check at release time.

- Plugin API updates: https://developers.figma.com/docs/plugins/updates/
- Update 140 (2026-09-30): https://developers.figma.com/docs/plugins/updates/2026/09/30/version-1-update-140/
- Plugin manifest / networkAccess: https://developers.figma.com/docs/plugins/manifest/
- SlotNode: https://developers.figma.com/docs/plugins/api/SlotNode/
- ComponentNode and component properties: https://developers.figma.com/docs/plugins/api/ComponentNode/
- Shared node properties: https://developers.figma.com/docs/plugins/api/node-properties/
- TextNode: https://developers.figma.com/docs/plugins/api/TextNode/
- GridTrackSize: https://developers.figma.com/docs/plugins/api/GridTrackSize/
- gridColumnSizes: https://developers.figma.com/docs/plugins/api/properties/nodes-gridcolumnsizes/
- VariableCollection: https://developers.figma.com/docs/plugins/api/VariableCollection/

Also keep `@figma/plugin-typings` current in the real implementation and use TypeScript strict mode for the production plugin.
