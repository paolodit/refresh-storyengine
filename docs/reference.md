# Technical reference

[Back to StoryEngine](../README.md) · [Developer setup](../CONTRIBUTING.md) · [Editor’s guide](editor.md)

The composer is registered as `refresh/story`. Inserting an independent article saves a group of native blocks in the post. A linked placement instead uses the renderer for a saved `rse_story` post with a schema in `_rse_story_schema`. The schema below applies to that second workflow.

## Story Schema

Schema `0.4` adds an optional top-level `art_direction` object. Legacy stories infer a treatment at render time, while newly planned stories save one of `systems_explainer`, `editorial_archive`, or `cinematic_visual_essay`. Scene metadata is composed for every module and may be explicitly locked with `composition_locked` when a bespoke module arrangement must be preserved.

The schema requires:

- `version`
- `meta`
- `plan`
- `modules`
- `assets`
- `style`
- `safety`

The validator recognizes these module types:

```text
editorial_hero, standfirst, editorial_text, chapter_marker, pull_quote,
image_quote_overlay, full_bleed_image, image_text_split, sticky_steps,
horizontal_scrolly, scrollpoints, timeline, comparison_split, framework_cards,
evidence_band, data_visual, diagram_model, callout_overlay, motion_layer,
video_interlude, video_background, stock_image_panel, generated_image_panel,
editorial_gallery, key_takeaway, cta_band
```

Module-specific quality guidance is available in **StoryEngine -> Module Library** and in [the module review](module-quality-review.md).

## REST endpoints

Use the authenticated WordPress editor context. For a signed-in request use the normal WordPress REST nonce and capability checks; never put provider keys in browser code. Endpoints live under:

```text
/wp-json/refresh-storyengine/v1/
```

Implemented endpoints:

```text
POST /analyse
POST /reading-plan
POST /edition-photo
POST /generate-plan
POST /generate-module
POST /generate-image-prompt
POST /generate-image
POST /generate-story-asset
POST /search-media/wp
POST /search-media/pexels
POST /search-media/unsplash
POST /import-asset
POST /approve-asset
POST /reject-asset
POST /enhance-asset
POST /enhance-asset-status
POST /preview
POST /create-demo-post
POST /create-all-modules-demo
POST /scan-theme
POST /test-openai
POST /test-pexels
POST /test-unsplash
POST /test-magnific
GET  /stories
GET  /story/:id
POST /story/:id
```

## Motion

The front end works without JavaScript. If JavaScript is available, StoryEngine initializes only `.rse-story` instances present on the page. Horizontal scrolly uses GSAP ScrollTrigger when the site provides it; otherwise StoryEngine uses its own vertical-scroll scrub on desktop and stacked panels on mobile.

Reduced motion is respected with `prefers-reduced-motion`.

## Testing

Use [the acceptance checklist](../tests/acceptance-checklist.md) and [packaging instructions](../CONTRIBUTING.md).
