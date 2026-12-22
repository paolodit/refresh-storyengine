# Editor’s guide

[Back to StoryEngine](../README.md) · [Try the example](demo/README.md) · [Connect services](integrations.md)

## Start in the WordPress editor

1. Add **Refresh Story** to a post or page. Paste plain text or Markdown, with blank lines between paragraphs. Use an optional `# Title`, `## Section`, `### Subheading`, lists, pipe tables, and `>` quotations. This is a limited Markdown reader, not an HTML importer.
2. Choose **Preview with AI** if configured. Cinematic starts with **Let AI select and sequence photography** enabled for users who can upload media. It sends the text, title, optional direction and up to 16 small image previews to OpenAI. Untick photography for text-only planning, or choose **Preview locally** to work without a key or provider requests.
3. Check desktop and phone layouts, colour, page width and whether the theme already shows the title. The preview is an approximation; check the actual theme before publishing. The contents disclosure uses core Details when available (WordPress 6.3+).
4. **Insert editable blocks** replaces only the composer. Save the post normally. The pasted text is temporary until insertion. Closing the preview returns to the text. Undo in WordPress to remove the inserted layout.

The result is a Group of core WordPress blocks. It is independent of the StoryEngine library. Text and images remain editable after deactivation. The magazine typography and responsive layout need the plugin's stylesheet. The contents links are ordinary anchors; edit them if you rename, remove or duplicate chapters.

### Directing a cinematic article

Use a full-width template with the theme's post title hidden if you want a headline inside the photograph. Choose **Cinematic** for a scroll-led feature or **Paper** for a quieter article. You can switch in the preview without making another AI request. Existing inserted articles are not automatically restyled.

- Choose a cover with room for text on the left. Check **Phone view** and use **Keep in frame** to protect the subject. In the preview, choose the publication label and a word to emphasise in the headline.
- Under **Direct a scene**, open a section, quote or **Another passage**. Give a line the screen to itself, or choose a still from the Media Library. Pick a full-screen backdrop, split interview or inline photograph. A full-screen scene can carry the next paragraph. A split image can stay in view alongside several paragraphs. Quotations keep their original attribution.
- To connect two moments, choose **Dissolve to** and add a second image. Or attach a short, silent, self-hosted background video with the photograph as its poster. Only use decorative footage; provide essential information in text. Uploaded video and motion must be enabled to select a loop. No external player is embedded.
- The AI can choose an opening photograph, frame a split quotation, hold on words alone, dissolve between two photographs and return to an earlier image. It references existing passages and numbered photographs, never supplies article HTML or arbitrary media URLs. Review, remove or replace its choices before inserting.
- Automatic selection uses editable Media Library images (at least 900 × 540, with a small local derivative). This includes unattached images. Photos attached to non-public or password-protected posts are skipped. Sites can exclude attachments with the `rse_allow_cinematic_attachment` filter (boolean, attachment ID).
- **Photography source** offers **Media Library only**, **Stock only**, and **Media Library + stock** when a provider is configured. Stock only does not read the library. Set up providers under **StoryEngine → Settings**. Review the source counts, terms and credits. Approval imports Pexels images; Unsplash images remain linked to the provider. Stock approvals expire after an hour.
- To compare, choose **Back to text**, switch sources or change the direction, then preview again and choose **Compare previews**. Jump by chapter and choose which version to keep editing. Only the selected version is inserted. Editing the article or headline discards the comparison.
- Motion follows normal scrolling and can be paused. Reduced motion or disabled JavaScript leaves readable text and still images. Mobile video is off by default. Check the result in your theme: a parent with scrolling overflow can prevent sticky positioning. The block editor shows a simplified editing layout after insertion. Return to the preview before inserting if you want to change the scene structure.

The cinematic reader loads its script on rendered film groups only. Cardo regular and italic are bundled locally under the SIL Open Font License (see [the font licence](../assets/fonts/cardo/LICENSE.txt)). The reusable `[refresh_story id="123"]` route uses its own saved story settings.

## Reusable shortcode workflow

1. Go to **StoryEngine → Setup Wizard** and complete the first-run configuration.
2. Go to **StoryEngine → New Story**.
3. Paste a normal source article, optionally add planning constraints, and run **Generate editorial review** to inspect the AI interpretation. StoryEngine saves the source and review as a draft at this point.
4. Use **Build story from this review** to create the exact-copy editorial spine, selected feature modules, and linked media briefs.
5. Review the human-readable story build. Each feature shows its linked source blocks, and the article source map lets you add passages to the active feature before StoryEngine rebuilds it locally. You can then switch layout or use **Refine from source with AI** for an explicit, source-grounded copy polish. Then open **Media Review** to search WordPress, Pexels, or Unsplash, or generate a purpose-built image. Choosing a remote image imports and optimises it automatically.
6. Save the story and use **Create private demo post** to inspect the mounted experience before publishing.
7. Use `[refresh_story id="123"]` or select an existing story in **Refresh Story → Use a reusable StoryEngine story instead**. Linked placements share one source and one renderer.

## LinkedIn Article Pack

The LinkedIn handoff is deliberately absent while a story is being built. It appears in the story editor only after the StoryEngine story is published and every media brief has a final decision.

1. Open the completed story and go to **LinkedIn Article Pack**.
2. Download the numbered bundle for the article body, publishing fields, sequence, and available local media.
3. Open LinkedIn's desktop article editor and copy the supplied title.
4. Upload the numbered cover, then use **Copy formatted article** to preserve LinkedIn-compatible headings, emphasis, lists, quotes, links, code, and dividers.
5. Replace each numbered marker with its matching media file, add the supplied alt text and credit, then finish the SEO and sharing fields.

This is a guided handoff. StoryEngine does not post to LinkedIn.

## Editing a published story

- Use **Edit story content** for wording, headings, module choices, and the StoryEngine summary.
- Use **Replace story media** to swap an approved image or video while retaining its media role and attribution workflow.
- Use **Edit post / layout** for the WordPress title, manual excerpt, template, categories, featured image, and surrounding block layout.
- These links appear under **StoryEngine** in the front-end WordPress admin bar and in the mounted-story card on the WordPress post editor.

StoryEngine supplies a clean excerpt from **Excerpt / social summary** when the mounted post has no manual WordPress excerpt. If an editor writes or changes the WordPress excerpt, the plugin treats that as authoritative and does not overwrite it.

## Upgrading from 0.8.x

Only Gutenberg and the shortcode are supported. Before updating, check existing pages on staging. Replace Elementor widgets with a linked block or shortcode using the same story ID. A standard shortcode saved through WPBakery still works, but its builder-specific row styling is gone. No pages, widget metadata or templates are automatically migrated. Keep a site backup and the previous plugin ZIP.

The theme controls edge-to-edge templates. Linked placements receive the `rse-story-mounted` body class. Independent articles are scoped to the `rse-edition` Group.

## Moving a story between sites

1. Install the same or a newer StoryEngine release on the destination site and complete **Setup & Brand** there. Enter provider keys directly on the destination; keys are never exported.
2. On the source site, open **StoryEngine** and choose **Export package** beneath the finished story.
3. On the destination site, open **StoryEngine**, choose the exported ZIP under **Move a story between sites**, and select **Import story package**.
4. StoryEngine creates a new draft, imports its local images into the destination Media Library, remaps attachment IDs, and preserves creator/source attribution. It does not publish or create a public page.
5. Review the imported story and media, create a private preview, then mount the new destination story ID on a Page using its displayed shortcode.

Do not use the raw advanced JSON editor as a site-transfer mechanism: WordPress attachment IDs are site-specific. A StoryEngine package is intentionally limited to one story and its referenced media; it does not include API keys, global settings, users, logs, or unrelated WordPress content.
