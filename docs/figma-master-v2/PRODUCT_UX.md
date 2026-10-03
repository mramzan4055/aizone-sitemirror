# Product UX — Figma Export and Update

## SiteMirror side

`Export -> Figma` opens:

1. **Screens** — routes/states/viewports/themes.
2. **Fidelity** — Editable First / Balanced / Pixel First.
3. **Design intelligence** — Tokens, Components, Interactions, Motion.
4. **Preflight** — fonts/assets/unsupported features/estimated native-vs-fallback output.
5. **Export** — `.smfig` or local Live Link.

## Figma plugin side

Tabs/modes:
- Import
- Update
- Conflicts
- QA
- Settings

### Import
- select bundle;
- preflight first;
- choose destination page/section;
- import with progress/cancel;
- completion report with `Go to warnings`.

### Update
Show project/revision and modes:
- Smart Update (recommended)
- Strict Sync
- Replace selected screens

### Conflicts
Each conflict shows:
- layer;
- field/category;
- last imported/base;
- designer current;
- SiteMirror incoming;
- Keep designer / Use SiteMirror / Apply choice to similar.

### QA
- reference vs generated visual preview/diff;
- geometry drift count;
- fallback layers;
- missing/substituted fonts;
- unsupported motion/interactions.

## Generated Figma organization

Recommended:
- Page: `SiteMirror — <project>`
- Section per route or feature
- Frames named `<route> / <viewport> / <theme> / <state>`
- optional `Design System` page/section for Variables, styles and master components
- optional `Import Report` section with non-sensitive summary, not giant debug dumps.

Generated layers should be human-readable; stable IDs live in plugin data, not layer names.
