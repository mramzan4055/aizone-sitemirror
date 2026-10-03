# Safe Re-import / Merge Protocol

## Why this is a release gate

A useful Figma export will be imported more than once. Designers will also edit the generated file. Re-import must therefore distinguish source changes from human changes.

## Modes

### Smart Update — default
Apply source changes only when the corresponding Figma field still equals the previous imported base. Preserve human edits. Report conflicts when both sides changed the same managed field.

### Strict Sync
SiteMirror source wins for managed fields. Unmanaged designer layers remain untouched unless they are inside a region explicitly designated replaceable.

### Replace Screen
Create/replace the selected generated screen from scratch. Use for recovery or deliberate reset.

## Three-way rule

For every managed field:

```text
base     = value imported last time
current  = value currently in Figma
incoming = value from new SMFIG
```

- `current == base` and `incoming != base` -> APPLY_SOURCE
- `current != base` and `incoming == base` -> PRESERVE_USER
- `current == incoming` -> NOOP
- all three differ -> CONFLICT in Smart mode
- Strict Sync turns conflicting managed fields into APPLY_SOURCE

Comparisons are canonical/tolerance-aware. Geometry floats use a tolerance; paint/text structures use deterministic canonical hashes plus semantic comparison where needed.

## Node matching

1. exact `projectId + screenCaptureId + nodeCaptureId`;
2. explicit source rename/move mapping from SiteMirror AST when available;
3. high-confidence structural/source match only as a migration tool, never silently;
4. otherwise treat as add/delete candidate.

## Deletes

Smart mode must not automatically delete a generated node that has been materially edited by the designer. Mark it as an orphan conflict and offer:
- Keep detached
- Delete
- Convert to local/manual layer

## Designer-added layers

Layers without SiteMirror ownership metadata are unmanaged. Preserve them. If their parent is replaced, move them to a `Preserved manual layers` frame unless the user explicitly chooses destructive replacement.

## Component/variable changes

Component property definitions and Variables require the same merge philosophy. Never rename/delete a designer-modified token or component property based only on a heuristic candidate change.

## Transaction model

1. preflight incoming bundle;
2. scan current generated page/section;
3. build complete merge plan without mutating canvas;
4. show conflict summary;
5. create/update in a staging area where possible;
6. apply transaction;
7. record new base snapshot only after success;
8. on failure, remove staging nodes and leave previous generated content intact.

## Required tests

- same import twice -> zero visual change;
- source-only change -> updates;
- user-only change -> preserved in Smart mode;
- same field changed both sides -> conflict;
- Strict Sync overwrites managed conflict;
- designer-added child survives Smart Update;
- deleted source node with designer edit is not silently destroyed;
- node moves retain identity;
- changed text content does not create duplicate layer when identity is stable.
