# Changelog

## 0.12.1

- Keep the desktop Reading preview within the WordPress modal when the editor wraps its children. The settings column scrolls independently. Saved blocks and the front-end reader are unchanged.
- Add a fictional sample with a local reader, film and editor guide. Demo media stays out of the plugin ZIP.
- Link the plugin to GitHub and credit Refresh Creative & TwoGuysOneCat. No data migration is required.

## 0.12.0

- Choose Media Library, stock only or both in the Gutenberg composer. Stock only skips all library searches. Look for an intimate detail, a setting and an action across the configured providers, and show searches, candidate counts and credits in the preview.
- Compare two versions of the same article by chapter. Reopen either in the editor without another AI request. The earlier version lives only in the current editor session.
- Order the photo strip by passage. Count a returning image once and exclude hidden dissolves when approving media. In new native editions, link Unsplash photos with photographer attribution and confirm selection on approval. Keep Pexels imports behind approval.
- Add offline provider and composition checks, release packaging and GitHub checks. No migration of existing blocks or shortcode stories.

## 0.11.0

- Make AI preview with automatic photography the primary Cinematic workflow when configured. Keep local preview and manual selection available.
- Let the model see up to 16 image previews and plan the cover, framing, dissolves, text-only pauses and recurring images together. Review the sequence and change any choice before inserting core blocks.
- Search eligible WordPress photographs and optionally configured stock providers. Require approval before importing selected stock images and retain credits. No changes to existing posts or shortcode stories.

## 0.10.0

- New Gutenberg compositions start in Cinematic. Paper remains available. Previously inserted articles and linked shortcode stories are unchanged.
- Direct full-screen passages, split interview scenes, dissolves, optional muted video, image framing and typographic pauses. Select media in WordPress. Adjust a scene and check the scroll in the preview before inserting ordinary editable blocks.
- Add optional cinematic AI suggestions anchored to existing passages. The author controls which images or videos appear; the model cannot insert markup or media.
- Add a reader-controlled pause, reduced-motion and still-image fallbacks, chapter shortcuts and locally bundled Cardo type (OFL, see assets/fonts/cardo/LICENSE.txt).

## 0.9.0

- Compose an article from plain text or Markdown inside Gutenberg. Preview locally or request a bounded AI editorial pass. Review each suggestion, select photographs, and insert standard WordPress blocks.
- Add responsive reading layouts, a chapter index, attributed pull quotes, editable tables and grouped explanations. No front-end JavaScript required for native articles.
- Keep linked Gutenberg placements and `[refresh_story id="123"]`. Remove the Elementor widget and WPBakery mapping. Check old placements before upgrading. There is no automatic page conversion.
- Keep the original text when features overlap. Reject unsupported source references, leave generated features pending, and omit automatic promotional endings.
- Use GPT-6.3 Astra on new configurations. Keep existing model choices and request non-stored Responses.

## 0.8.49

- Packages the optional information-backdrop treatment with portable ZIP paths for Linux WordPress hosts.
- Removes temporary activation-trace artifacts left by a failed package diagnostic.

## 0.8.48

- Aligns compact introductory author notes with the standfirst reading edge at desktop widths.
- Allows one deliberately chosen full-width backdrop on comparison and framework-card scenes, with separate strong light and dark legibility veils.
- Keeps native information-design modules image-free by default while teaching the planner when a single non-consecutive rhythm break is earned.

## 0.8.47

- Keeps diagram stage labels compact by resetting the inherited full-width pseudo-element inset before rendering each pill.
- Gives source and reference chapters a stable styling hook with legible, keyboard-visible outbound links.
- Verifies that safe story HTML preserves `href`, new-tab `target`, and link-relation attributes used by editorial references.

## 0.8.46

- Gives immersive definition source chapters a single-column reading flow so their full-width media cannot overlap the sticky source heading.
- Keeps the source heading, lede, definition image, and resumed prose in a clear vertical sequence at desktop and tablet widths.

## 0.8.45

- Preserves safe classed `div` wrappers used for source-backed scenario and definition chapters when stories are saved.
- Prevents editorial grouping added by the planner from disappearing before front-end rendering.

## 0.8.44

- Groups source-backed definition labels and key statements into one preserved editorial chapter.
- Supports a dedicated full-width dark photographic treatment for definition chapters without reordering source material.
- Places definition photography inside the grouped chapter while keeping the surrounding source section readable.

## 0.8.43

- Group short real-world scenarios into one intentional source-story panel while preserving every source paragraph and coverage ID.
- Add inline editorial media breaks for long source sections, including wide pathway imagery and split server/infrastructure imagery.
- Render approved key-takeaway and CTA photography on the full-width outer section instead of trapping it inside a rounded inner card.
- Add an immersive definition treatment with partial source replacement so transformed source lines do not repeat in the prose spine.
- Use the progressive ink reveal for systems-explainer standfirsts without the old indented rule, and tighten introductory author notes into compact square-cornered boxes.

## 0.8.42

- Strengthen the dark-source lede override so generic first-paragraph styling cannot reduce contrast over photography.

## 0.8.41

- Remove a promoted introductory byline from standfirst copy so the author note cannot appear twice.
- Keep source-section ledes legible when a dark photographic treatment is selected.

## 0.8.40

- Carry explicit dark or light-veil media direction onto the linked module automatically, keeping backdrop art direction deterministic even when model surface metadata is incomplete.

## 0.8.39

- Preserve the saved light or dark surface direction for any module that carries an approved backdrop, so scene composition cannot wash out intentional media overlays.

## Unreleased

## 0.8.38

- Corrected the source-decoration relevance scorer used during story rebuilds and added a regression case that exercises heading-aware backdrop placement.

## 0.8.37

- Matched source-spine backdrop art direction by source overlap and heading meaning, preventing a wide visual brief from landing on the neighbouring source section.

## 0.8.36

- Preserved planner-selected backdrop art direction on exact source-spine sections instead of silently discarding media-bearing editorial-text decisions.
- Moved introductory bylines into the opening orientation and merged consecutive heading-only source blocks without publishing repair-loop placeholder copy.
- Added optional image backdrops for earned closing takeaways and complete systems-explainer treatments for source, evidence, practical-step, takeaway, and CTA backdrops.
- Balanced four-item evidence bands as two-by-two grids and raised matrix labels, source-table headers, comparison labels, source subheads, diagram stages, relationship notes, and closing copy to readable sizes.
- Aligned systems-explainer display typography with the stronger editorial treatment and corrected statement-box measure and padding.

## 0.8.35

- Selected semantic icons from card titles before scanning supporting body copy, preventing incidental words such as “supplier” or “staff” from overriding the intended concept.

## 0.8.34

- Prevented late treatment styles from producing dark-on-dark statements, comparison headings, and CTA buttons or low-contrast diagram and framework copy.
- Gave systems-explainer image splits a dark editorial copy panel and assigned distinct semantic icons to human review, sensitive information, suppliers, and performance evidence.

## 0.8.33

- Kept single-line bold Markdown emphasis as editorial statement copy instead of misclassifying it as an empty quotation with a citation.
- Raised image-split body copy to the same readable editorial scale used by the stronger reference story.

## 0.8.32

- Made pasted source and planning-note saves entity-idempotent, preserving ampersands and Markdown quote markers across repeated edits.
- Calculated source coverage from the final composed schema, retained meaningful level-one source headings, and blocked publication when source blocks are omitted.
- Removed review-loop questions and risks that human planning notes explicitly disprove.
- Stopped native cards, diagrams, comparisons, timelines, and steps from creating external media decisions.
- Rendered unattributed author emphasis as editorial statements, introduced source ledes and author-note semantics, and added richer native card, diagram, evidence, scenario, and CTA treatments.
- Matched the systems-explainer heading weight and reading scale to the stronger editorial treatment and raised undersized image-split copy to an accessible reading size.
- Added semantic summary-card handling, integrated diagram relationships, concise percentage-point display, improved Lucide icon selection, and publication warnings for incomplete CTAs.

## 0.8.31

- Replaced rejected generation prompts and generation actions on stock-only media cards with a single plain-language stock-route explanation.

## 0.8.30

- Removed dangling articles and prepositions exposed when long stock-provider queries are shortened.

## 0.8.29

- Removed editorial role phrases from the beginning of stock queries before applying provider word limits, leaving the concrete subject and setting intact.

## 0.8.28

- Removed internal planner roles, module IDs, and dangling prompt fragments from stock-library queries, and replaced media-card jargon with plain editorial labels.
- Hid image-generation actions when a saved brief explicitly requires stock or approved client imagery.
- Recognised qualitative data matrices as matrices in publication checks instead of demanding invented numeric values.
- Removed unrequested stock-photo backdrops from native data matrices and stripped leaked sequence numbers from generated feature headings.

## 0.8.27

- Added publication-quality checks that block unresolved feature approvals, reader-facing placeholders, missing evidence values, and paragraph-length display headings, with one explicit approval action for a structurally sound feature build.
- Normalized `stat`, `metric`, and `number` aliases to the canonical evidence `value` contract and retained render-time compatibility for existing saved stories.
- Prevented surface-tone overrides from breaking horizontal-scrolly contrast across art-direction treatments.
- Split oversized source headings into a concise heading and preserved reading copy, capped generated stories at eight earned feature modules, and removed orphaned media briefs.
- Made Media Review distinguish external media decisions from native StoryEngine information-design sections.
- Hardened story HTML, REST/form input handling, schema shape and size validation, and media-provider response mapping against malformed or executable content.
- Restricted Unsplash credential-bearing callbacks to the official HTTPS API origin and expanded diagnostic-log secret redaction.
- Added bounded, streamed remote image downloads with MIME, byte-size, and pixel-count checks before WordPress sideloading.
- Hardened story-package ZIP imports against traversal, links, duplicate paths, excessive entries, oversized expansion, unsafe manifest references, and unsupported media.
- Removed executable DOM HTML sinks from admin/front-end JavaScript and limited provider connection tests to the selected provider key.

## 0.8.26

- Added a LinkedIn Article Pack that appears only after a story is fully completed and published, keeping the story-build workflow unchanged.
- Added a five-step LinkedIn publishing sequence with formatted rich-text copy, numbered media markers, SEO and sharing fields, and final preview checks.
- Added a downloadable LinkedIn ZIP containing the article body, publishing fields, a guided sequence, and numbered local media with remote/large-file sidecars.
- Converted source tables into LinkedIn-compatible structured lists and retained supported headings, emphasis, lists, quotes, links, code, and dividers.

## 0.8.25

- Added an editable excerpt and social summary to the story editor and used it before WordPress can build an automatic excerpt from rendered media credits.
- Populated and maintained explicit mount excerpts while preserving any excerpt manually edited in WordPress.
- Added builder-neutral mount discovery for shortcodes, WPBakery, Gutenberg blocks, and Elementor widgets.
- Added live admin-bar and WordPress editor links that clearly separate story content, story media, and host-post layout editing.
- Added Gutenberg wide/full alignment support and direct story-editing links, plus conventional Elementor asset dependencies and editing guidance.

## 0.8.24

- Preserved effective typography, colour, spacing, and motion design tokens inside exported story packages so destination-site defaults no longer change the imported story.
- Added per-story font stacks to the renderer while retaining site-wide brand settings as the fallback for older stories.
- Aligned full-bleed stories to the scrollbar-safe viewport width without making assumptions about the host theme's page shell.
- Reduced the cinematic closing headline at phone widths to keep wide display faces inside the viewport.
- Raised the available administrator memory/time budget during story-package imports to reduce partial media migrations on constrained hosts.

## 0.8.23

- Preserve Markdown quote line boundaries after WordPress converts them to `<br>` tags, so existing stories render clean quotation text and a separate attribution.

## 0.8.22

- Normalized legacy Markdown quote paragraphs into semantic editorial blockquotes with clear attribution styling.
- Coalesced multi-paragraph source quotations during article parsing and recognized plain-language author lines as citations.
- Elevated the opening paragraph of cinematic source sections into a consistent editorial lede on desktop and mobile.

## 0.8.21

- Added one-story package export and import for moving finished stories between WordPress sites.
- Included source copy, story schema, art direction, attribution metadata, and referenced local images while excluding API keys and global settings.
- Made package imports draft-only, remapped destination attachment IDs, and added archive traversal, entry-count, and expanded-size checks.

## 0.8.20

- Reset inherited desktop sticky offsets on mobile so the editorial intro clears the first connected step reliably.

## 0.8.19

- Applied cinematic edge-to-edge media treatment to every renderer-backed split panel type, including generated and stock panels.
- Verified the live CTA renderer and corrected the deployment path so long closing copy is actually condensed at render time.

## 0.8.18

- Removed unexplained cinematic split and overlay gutters and restored full-strength documentary imagery.
- Added compact CTA rendering and planning constraints so closing actions stay lean and decisive.
- Strengthened mobile source ledes, quote positioning, scrolly density, matrix wrapping, and sticky-step spacing.

## 0.8.17

- Harden decision-card heading leading against host themes that impose fixed table-cell line heights.

## 0.8.16

- Shortened the cinematic ink-reveal runway so standfirsts resolve before the reader reaches the next scene.
- Removed the redundant horizontal-story progress rule and refined decision cards with reliable leading and complete grid borders.
- Rebuilt connected sticky steps around a slower scroll-led path that begins and ends at the numbered markers.
- Added an engine-level closing-reading scene that echoes the opening scale and reveal rhythm immediately before an earned CTA.

## 0.8.15

- Close the cinematic cascade around pinned horizontal rails so their sticky positioning cannot be overwritten by the general treatment layout.

## 0.8.14

- Measure each horizontal sequence's real intro, media, rail, and reading distance to reserve an exact pinned runway instead of relying on a viewport-height estimate.

## 0.8.13

- Reserved the complete vertical reading runway for pinned horizontal sequences and inset the track so the opening panel remains readable as movement begins.

## 0.8.12

- Added neighbour-aware scene metadata so rendered modules expose their previous and next editorial roles, surfaces, and transitions.
- Rebuilt cinematic standfirsts with an accessible scroll-led ink progression.
- Recalibrated pinned horizontal stories around the rail's actual sticky range so every panel receives readable scroll time.
- Extended sticky image and video backdrops across the full module and added an interactive connected-step progress line.
- Hardened cinematic layout continuity, hero leading, split seams, decision matrices, and media CTA spacing.

## 0.8.11

- Rebuilt the Cinematic Visual Essay treatment around a disciplined two-colour palette with solid publication rules instead of decorative multicolour gradients.
- Reworked source-preserved editorial sections with one coherent folio rail, wider balanced headings, stronger active states, and optional contextual inline media.
- Added image and muted-video backdrop support to pull quotes and sticky steps, including reduced-motion playback handling and Pexels video decisions in Media Review.
- Strengthened principle cards, decision-path matrices, split-image chapters, horizontal scrolly focus, and cinematic CTAs with bolder but cohesive interaction and typography.
- Added optional faint image backdrops for decision matrices and improved media guidance so one earned ambient video can become a story chapter instead of a separate decorative block.

## 0.8.10

- Elevated Cinematic Visual Essay modules with stronger editorial typography, full-width image moments, quote-position variants, branded color contrast, and scene-aware continuity.
- Replaced generic qualitative tables with principle-card and decision-path presentations that remain readable on mobile.
- Made horizontal scrolly panels progress through one focused card at a time, with a stacked reduced-motion and mobile fallback.
- Removed duplicate source heading numbers and blocked production notes or image briefs from leaking into public story copy.
- Added schema and prompt support for module presentation and quote positioning, plus stronger source-treatment guidance to avoid repeated content.
- Refined a sample story with a more relevant Pexels visual and reader-facing module copy.

## 0.8.0

- Added three publication-level art-direction treatments: Systems Explainer, Editorial Archive, and Cinematic Visual Essay.
- Added a scene composer that gives every module a narrative role, energy, transition, surface, and treatment-specific layout while upgrading legacy stories at render time.
- Added an art-direction selector to Story Build Review so editors can change the whole publication's visual world without altering source copy or approved media.
- Reworked the Systems Explainer treatment with a coherent signal-line motif, stronger cover and standfirst typography, editorial reading scenes, connected frameworks, decisive comparisons, visual models, statement quotes, and a stronger close.
- Added scene-aware scroll progress and active-scene state with reduced-motion support.
- Made OpenAI image generation inherit the saved story treatment, visual language, image direction, and restrained brand palette.
- Bumped the portable story schema to `0.4` while retaining render-time compatibility with older stories.

## 0.7.1

- Unified media decision state across the story list, editor, and media review queue.
- Added explicit media review progress, unresolved-first ordering, and a clear preview continuation action.
- Updated generated and selected visuals in place without leaving stale workflow counters.

## 0.7.0

- Added a render-time composition pass that removes source/feature duplication, establishes deliberate surface rhythm, and improves existing stories without requiring regeneration.
- Added per-module source treatment, neighbouring-module context, and an explicit best-fit review inside the story builder.
- Reworked cornerstone typography, standfirsts, pull quotes, cards, comparisons, diagrams, steps, callouts, icons, and generated-diagram fallbacks into one restrained brand-token system.
- Split stock search terms from generation prompts, made stock the default recommendation, and added persistent generated-image and diagram house-style settings.
- Made media selection and image generation update independently in place so editors can continue reviewing other visual slots without page reloads.

## 0.6.9

- Made the article source map directly usable: focus a module's source field and add source blocks from the map without manually typing every ID.
- Kept the active source selection visibly highlighted and announced source-map actions for keyboard and screen-reader users.

## 0.6.8

- Added a browsable article source map and editable source anchors for every feature module.
- Changing a feature's source blocks now validates the IDs and deterministically rebuilds the existing layout from the selected article context before an optional AI refinement.

## 0.6.7

- Added an explicit per-module AI refinement action that uses only the module's linked source blocks and preserves its source anchors, media links, approval state, and data values.
- Added module-level source context inside the story-build editor, so editors can compare every refinement with the supplied article passage before publishing.
- Added cornerstone editorial checks for feature pacing, source grounding, proof moments, reader close, and unresolved media decisions.

## 0.6.6

- Added a nonce-protected story delete control that moves the StoryEngine record to WordPress Trash while leaving mounted pages intact.
- Reworked layout swaps so the selected feature module is rebuilt from its linked, preserved source paragraphs by default, with relevant approved media retained.
- Kept module-review context after save: the edited card reopens, scrolls back into view, and confirms that the saved result is ready for review.

## 0.6.5

- Reframed the StoryEngine landing screen as a pipeline dashboard with readiness counts, progress, mounted-preview links, and a single recommended next action per story.
- Split ongoing configuration into focused Connections, Brand & Design, Workflow, and Advanced tabs while keeping the guided Setup & Brand flow available.
- Added provider-readiness indicators and a persistent configuration save action.
- Added a sticky story-review command bar linking source, editorial interpretation, story build, media, preview, and the next required decision.
- Reused existing private preview posts and exposed direct preview and mount-edit links instead of repeatedly offering to create another demo post.
- Detects published WordPress posts and pages that mount each story, so published work links directly to its live page and editor.
- Hardened option saving so setup and settings screens preserve fields they do not submit; added bounded limits and repaired legacy zero values during upgrade.

## 0.6.4

- Cleared stock-provider source and creator metadata when a media slot is replaced by a generated image.
- Replaced stale stock alt text with a role-appropriate generated-image description.
- Avoided recompressing already-small provider images when doing so would only increase their file size.

## 0.6.3

- Rendered approved visual assets inside diagram, framework-card, sticky-step, and horizontal-scrolly modules instead of leaving those media decisions unused.
- Used contain-safe presentation for informational graphics and cinematic cropping for photographic feature visuals.
- Suppressed legacy icon-system stock assets in favour of the bundled semantic icon treatment.

## 0.6.2

- Split concise stock-search terms from the detailed generation/enhancement brief on every media card.
- Ensured prompt polishing, OpenAI generation, and Magnific enhancement use the richer editorial brief without degrading stock search relevance.

## 0.6.1

- Cleared stale provider-specific metadata whenever an editor chooses a replacement image from another source.
- Added a visible path to enable image generation when an OpenAI key exists but generation is disabled.
- Converted oversized photographic PNG imports to WebP when the host WordPress image editor supports it.

## 0.6.0

- Fixed Unsplash imports by deriving a safe filename extension from the downloaded image MIME type.
- Made remote image selection approve, import, resize, compress, and generate responsive WordPress sizes in one action.
- Added visual-brief polishing and editor-approved OpenAI image generation directly to each media decision.
- Added Magnific 2x enhancement jobs with persistent status checking and automatic import of completed results.
- Expanded attribution details and stored optimisation notes for each imported image.
- Added human-readable per-module layout, copy, repeated-item, remove, and restore controls while protecting the source article spine.
- Added bundled Lucide-compatible icon treatments and retired icon-system media searches from new plans.

## 0.5.18

- Replaced theme-scan secondary-colour candidate ranking with a smaller RGB-distance check and the established complementary fallback.

## 0.5.17

- Made homepage palette scanning prefer a genuinely distinct secondary hue instead of another shade of the accent colour.
- Falls back to a calculated complementary colour only when the host site exposes no credible contrasting brand colour.

## 0.5.16

- Made source copy, feature introductions, card copy, diagram labels, comparisons, and CTA copy independent of host-theme root font-size changes.
- Raised key component text to accessible editorial sizes on desktop and mobile.

## 0.5.15

- Removed inherited mobile side padding and radius from editorial heroes so the opening image remains genuinely full bleed.
- Tightened specialist card padding on narrow screens while preserving readable single-column fallbacks.

## 0.5.14

- Enabled vertical-scroll horizontal scrubbing without requiring GSAP, while retaining native swipe and stacked reduced-motion fallbacks.
- Rendered item `heading` values as visible card titles when a model omits the synonymous `title` field.
- Tightened comparison and diagram cards and removed unrelated decorative corner marks.

## 0.5.13

- Marked the containing WPBakery row as the StoryEngine mount row and removed inherited top/bottom section padding.
- Added a front-end body-class fallback for dynamic shortcode mounts.

## 0.5.12

- Added a mounted-story body class and removed duplicate host-theme page-title heroes on shortcode pages.
- Repaired the media hero layout so its image remains full bleed and its editorial copy overlays the image instead of flowing beneath it.
- Removed generic module padding from the hero while retaining the host navigation and footer.

## 0.5.11

- Slashed JSON at every WordPress meta persistence boundary so core metadata handling cannot strip structural escapes.
- Covered editor saves, editorial reviews, REST generation and updates, media decisions, and fixture creation with the same persistence rule.

## 0.5.10

- Fixed story and review persistence when valid JSON contains escaped quotes inside preserved HTML.
- Prevented the registered WordPress meta sanitizer from unslashing already-normalized JSON and silently storing an empty schema.

## 0.5.9

- Added an explicit fifth publishing step with visible draft/published status and manual publish/unpublish controls.
- Blocked publication until the saved schema validates and every media brief has been approved, imported, or rejected.
- Kept unpublished shortcode output private to authorised editors while making the public transition understandable in the editor.

## 0.5.8

- Validated diagram relationships against generated nodes, removed broken endpoints, and rendered connections with human-readable node names.
- Added semantic media-brief routing so hero, framework, scrolly, diagram, and toolkit assets attach to the module they actually describe.
- Used module relevance scoring to repair plausible-looking but incorrect model-supplied module IDs.
- Made each normalized asset record authoritative so stale model-supplied module attachments cannot duplicate a brief across the story.

## 0.5.7

- Hardened specialist-module completion against malformed scalar and empty-object item data from model responses.
- Added source-backed recovery when generated module items contain no usable editorial content.
- Normalised scalar comparison sides into complete, renderable perspectives.

## 0.5.6

- Expanded the planner's module contract so specialist modules receive their actual required fields instead of generic heading/body copy.
- Added source-backed structural completion for framework, comparison, diagram, sticky, scrolly, evidence, timeline, scrollpoint, and callout modules so valid feature choices cannot disappear silently.
- Added sequential relationship fallbacks for diagram models when the planner supplies nodes without explicit connections.

## 0.5.5

- Aligned editorial-review and story-plan timeouts/output budgets with long cornerstone articles to avoid truncating otherwise valid structured responses.

## 0.5.4

- Increased and bounded editorial-review output for long cornerstone articles so strict structured reviews do not exhaust their response budget.
- Saved replacement source copy before calling OpenAI and cleared stale review/plan data, preventing old interpretations from being shown for new articles when a provider call fails.

## 0.5.3

- Fixed StoryEngine CPT capability mapping so enabling the plugin no longer reinterprets WordPress's global `manage_options` capability as a post meta capability.
- Kept all StoryEngine primitive actions administrator-gated while using unique meta capabilities for individual story reads, edits, and deletes.

## 0.5.2

- Removed the global bootstrap singleton function and guarded bootstrap constants/autoloader registration against duplicate inclusion during WordPress activation checks.

## 0.5.1

- Made horizontal scrolly modules recover cleanly across responsive mode changes, font loading, content resizing, reduced-motion preferences, and script fallbacks.
- Suppressed empty visual modules and strengthened evidence, data, diagram, gallery, and full-bleed video presentation.
- Rendered model-level relationships as an accessible connection map and preserved video posters, captions, source credits, and caption tracks across embed and direct-video modes.
- Removed unnecessary activation-time option initialization; the normal versioned admin upgrade routine now owns initialization and migration work.

## 0.5.0

- Fixed editorial review generation with a strict review-specific OpenAI schema, incomplete-response handling, and response-specific error messages.
- Fixed generated-story Unicode and newline corruption caused by unslashing programmatically generated JSON.
- Added a deterministic source-preserving editorial spine so every supplied section remains in the story while AI-selected modules act as enhancements.
- Added Markdown-aware source headings, quotes, lists, and tables with full editorial typography.
- Normalized generated card, diagram, comparison, and step descriptions so useful model output is no longer rendered as empty cards.
- Linked media briefs to target modules, normalized suggestion states, and added a searchable WordPress, Pexels, and Unsplash media-review workflow.
- Reworked the story editor around Source, Editorial Review, Story and Media, and Private Preview stages, with human-readable plan and media summaries.
- Added source-only draft saves, automatic review persistence, story-specific media queues, and stage-aware next actions on the Stories screen.
- Prevented AI plans from self-approving media or inheriting placeholder module content, and added usable fallback search briefs for every proposed visual.
- Simplified activation so the private non-rewritten story type is registered during normal WordPress startup instead of performing unnecessary rewrite work.
- Rejected non-StoryEngine post IDs centrally across editor, REST, schema, and media mutation paths.
- Added separate display and body font stacks and improved host-page heading-font detection.

## 0.4.4

- Hardened StoryEngine access so admin screens, story CPT editing, builder story selectors, and mutation REST endpoints require the plugin capability, defaulting to `manage_options`.
- Disabled REST exposure for StoryEngine CPT/meta and blocked public rendering of draft/private story shortcodes unless the current user can edit the story.
- Replaced broad post HTML handling with a narrower editorial allowlist for story schemas, module text, source articles, captions, and credits.
- Added safer media and video URL handling, including HTTPS-only asset imports, approved public-network import hosts, and allowlisted video embeds.
- Added defense-in-depth checks before schema, asset, fixture, and demo-post writes.

## 0.4.3

- Added an AI editorial review step for pasted articles, with reader promise, thesis, narrative arc, module strategy, media opportunities, risks, questions, and CTA direction.
- Updated the New Story editor so pasted source copy and planning notes persist across scan/review/plan actions.
- Renamed the lightweight count action to Quick scan and added a planning brief field for optional human constraints.
- Fed approved review context into story plan generation and stored the review alongside the story.
- Normalized generated story schemas before validation so good plans are not rejected for missing starter fields or default safety/style data.
- Increased the OpenAI planning timeout and replaced raw cURL timeout text with a useful editor-facing recovery message.

## 0.4.2

- Added native WordPress colour pickers to Setup Wizard and Settings brand fields, including highlight and gradient defaults.
- Improved host-site colour scanning with weighted homepage colour scoring, derived gradient colours, and complementary highlight suggestions.
- Made captured font stacks drive the actual StoryEngine component typography variables.
- Prevented duplicate StoryEngine Stories admin table rendering.

## 0.4.1

- Expanded the brand scanner so it samples the host homepage, inline CSS, same-site stylesheets, Google Font hints, and theme metadata before filling editable colour/font defaults.

## 0.4.0

- Added a host theme scan action on Setup Wizard and Settings pages to fill editable brand colour and font defaults from available WordPress theme palette/typography signals.
- Added default brand colour options and used them as renderer fallbacks for stories without local style overrides.

## 0.3.9

- Refined all-module QA presentation: tighter horizontal scrolly spacing, comparison hover/active affordances, numbered framework markers, evidence-band backdrop support, automatic diagram stage lozenges, and safer media-panel caption layering.

## 0.3.8

- Tightened scroll-driven active states so horizontal scrolly panels, scrollpoints, and timeline entries activate near the viewport center rather than all becoming active when broadly visible.

## 0.3.7

- Upgraded module-level editorial polish: full-bleed image notes, richer sticky steps, vertical-scroll horizontal scrolly fallback with 2.5-panel peek, refined scrollpoint and timeline activation, stronger framework/evidence/data/diagram treatments, full-width video background, and more substantial takeaway/CTA styling.

## 0.3.6

- Changed reveal styling so modules and component content never depend on opacity hiding; scroll effects now enhance already-visible content instead of risking blank sections on host themes with script conflicts.

## 0.3.5

- Made front-end reveal effects fail open: content remains visible by default, and the hidden-before-reveal layer only activates after the plugin confirms scroll reveal state is working on the page.

## 0.3.4

- Added a viewport-sync fallback for module and item reveal states so scroll effects remain visible even when IntersectionObserver callbacks are delayed or suppressed by the host page/browser.

## 0.3.3

- Added a cohesive component-system layer for all front-end story modules, including editorial typography tokens, stronger section family treatments, active scroll states, timeline/comparison reveal parity, and count-up data moments.

## 0.3.2

- Added advanced editorial motion and visual polish: scroll progress, reveal choreography, image load states, soft parallax, richer section treatments, and refined media/credit presentation.

## 0.3.1

- Fixed OpenAI connection tests for GPT-5-family text models by omitting unsupported temperature parameters.
- Clarified Unsplash Access Key setup, added linked attribution metadata, and tracked Unsplash download URLs when assets are approved or imported.
- Added Magnific API key storage and connection test wiring.
- Added local editorial-experience reference notes for visual polish.

## 0.3.0

- Added WordPress plugin scaffold and namespaced architecture.
- Added guided setup wizard with readiness checks, provider fields, safety locks, and demo story seeding.
- Added all-module QA fixture story generation for reviewing every module type in one mounted page.
- Added one-click private all-module test post creation from the setup wizard and REST API.
- Added `rse_story` custom post type and story schema meta.
- Added core PHP renderer and 26 recognized module types.
- Added module quality catalog and Module Library admin page.
- Added shortcode, Gutenberg dynamic block, WPBakery element, and Elementor widget integrations.
- Added admin pages for stories, story editing, settings, media queue, prompt templates, and logs.
- Added OpenAI Responses API planner client and Image API generation client.
- Added WordPress media, Pexels, and Unsplash search clients.
- Added provider connection-test REST endpoints.
- Added module-specific starter payloads for the `generate-module` REST endpoint.
- Added per-user rate limiting for expensive REST actions.
- Added asset approval/rejection/import workflow.
- Added private demo post workflow and plugin noindex handling.
- Added scoped front-end CSS and progressive-enhancement JavaScript.
- Added README and smoke-test notes.
