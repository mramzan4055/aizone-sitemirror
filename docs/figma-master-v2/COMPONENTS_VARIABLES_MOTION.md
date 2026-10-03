# Design Intelligence — Components, Variables, Interactions and Motion

## Ordering principle

**Fidelity first, intelligence second.** The engine first proves the visual reconstruction. Componentization/tokenization may then refactor generated Figma structure only if visual QA stays inside tolerance.

## Component detection

Use evidence in this order:

1. SiteMirror-owned source AST/framework component identity;
2. repeated stable source structure + style/layout fingerprint;
3. repeated visual/semantic structure with high confidence.

A repeated rectangle is not automatically a component.

### Candidate model

Each candidate records:
- structural fingerprint;
- occurrences/screens/routes;
- variable fields (text, icon, image, boolean visibility, state);
- observed states;
- confidence and evidence;
- predicted component properties.

### Figma output

- Component for reliable repeated structure.
- Instances for occurrences.
- Component Set for observed variant axes.
- TEXT property for safe text substitutions.
- BOOLEAN property for optional sublayers.
- INSTANCE_SWAP for reliable nested-component substitutions.
- VARIANT for observed state/size/theme axes.
- SLOT for a reusable region whose child content legitimately varies freeform.

Do not create dozens of meaningless variants from every content difference.

## Slots

Slots are especially useful for cards, list items and layout shells where a region can accept variable child composition. Only introduce a Slot if:
- the wrapper is structurally stable;
- content variability is real across observed instances;
- the slot does not break Grid restrictions or other Figma constraints;
- min/max/preferred child rules can be inferred conservatively.

## Variables and tokens

### Preserve authored tokens first

Capture CSS custom properties before computed style flattening. Keep alias graph and per-theme values.

Map supported values into collections such as:
- Color
- Spacing/Size
- Radius
- Typography numbers/strings where useful
- Opacity
- Timing/Easing

### Modes

Create modes only from observed/known themes or source token modes: Light, Dark, High Contrast, Brand A, etc. Never invent a dark mode from colors alone.

### Composed color

When the source represents base color plus separate opacity, preserve this relationship using composed color variables where supported instead of flattening to RGBA.

### Inferred tokens

Repeated literal values can be suggested as tokens. Keep evidence/count and default inferred tokens to “suggested” unless the user selects aggressive mode.

## Styles

Use local Paint/Text/Effect/Grid styles when a reusable bundle of properties is more natural than a scalar Variable. Bind style fields to Variables where useful.

## Interactions

Safe mappings:
- `<a href>` external -> hyperlink/open URL;
- known internal SiteMirror route -> navigate to matching generated frame;
- same-page anchor -> scroll to target;
- observed modal/overlay trigger -> overlay reaction if capture evidence exists;
- observed state switch -> component variant change.

Never execute or translate arbitrary page JavaScript.

## Motion

Capture CSS transitions/animations before freezing the page.

Safe first mappings:
- opacity;
- translate X/Y;
- scale;
- rotation;
- supported color/effect transitions;
- timing/delay/easing when Figma Motion can represent them.

Repeated equivalent mappings may become reusable custom Motion animation styles. Unsupported 3D transforms, layout-dependent JS animations, complex SVG morphing or physics should remain static and be explicitly reported.

## Validation after intelligence pass

Run visual/geometry QA again. If token binding/componentization changes output outside tolerance, roll back the refactor while keeping the faithful native layers.
