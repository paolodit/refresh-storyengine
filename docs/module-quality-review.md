# Module Quality Review

Refresh StoryEngine now has a first-pass editorial quality catalog for all 26 v0.3 module types.

The catalog lives in:

```text
includes/Renderer/ModuleCatalog.php
```

It is used by:

- `SchemaValidator` to recognize module types and enforce module-specific required fields.
- `PromptBuilder` to give the AI planner editorial guidance.
- `REST\Routes::generate_module()` to return module-specific starter payloads.
- `StoryEngine -> Module Library` to give editors and implementers a visible review surface.

## Quality Bar

Each module is defined by:

- Editorial role
- Purpose
- Best use
- Avoid guidance
- Required fields
- Recommended fields
- Motion guidance

The current implementation is stronger than a generic card renderer, but it is still a v0.3 baseline. A production polish pass should test each module with real article material, approved media, and mobile screenshots.

## Best-Class Review Checklist

For each module:

- Does it have one clear editorial job?
- Does it preserve source meaning?
- Does it require source paragraph references?
- Does it avoid inventing claims, quotes, or evidence?
- Does it degrade to readable content without JavaScript?
- Does it avoid hover-only meaning?
- Does it remain useful on mobile?
- Does it respect reduced motion?
- Does media have alt text, captions, attribution, and approval state?
- Is the motion helpful rather than decorative?

## Current Status

Implemented:

- All 26 module types are cataloged.
- All 26 module types are recognized by schema validation.
- Core modules render server-side.
- Module-specific required fields are enforced.
- The demo schema exercises a richer set of premium modules.
- The all-module QA schema exercises every cataloged module in one private fixture story.
- The setup wizard and REST API can create a private all-module mounted test post for live QA.
- The generate-module endpoint now returns starter fields that satisfy each module type's required shape.

Still recommended:

- Visual QA in real WordPress themes.
- Screenshots across desktop, tablet, and mobile.
- Accessibility review with keyboard and reduced-motion settings.
- More bespoke renderers for `diagram_model`, `data_visual`, and `callout_overlay`.
- Real media examples for video, gallery, generated image, and stock image modules.
