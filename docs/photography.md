# A photographic edition in Gutenberg

Start with **Refresh Story** in the block editor. Paste copy in reading order, with an optional `#` headline and `##` chapters. Leave the direction blank for an independent pass. Keep Cinematic selected, then choose the source.

| Automatic source | What can appear in the contact sheet |
| --- | --- |
| Media Library only | Eligible local thumbnails. No provider photo search. |
| Stock only | Only configured stock providers. No Media Library query, even when there are no results. |
| Media Library + stock | Local candidates and a rotating selection from configured providers. |

A manual cover or replacement is an editor override, not part of the automatic search. Remove it if you want a completely fresh comparison. **Preview locally** does not request AI planning or stock search. You can also turn off automatic photography and still ask for an editorial pass. Nothing is automatically published.

## Configuration and limits

1. In **StoryEngine → Settings** enable AI planning and set a model with image input and structured output support. Use a model your API project can access. Prefer server-side constants for provider credentials (see [integrations](integrations.md)).
2. For stock, allow stock photography in Cinematic previews, enable image search for Pexels and/or Unsplash and configure the corresponding credentials. Test connections and reload the editor. No scraping or public-search fallback is built in. A failed search does not authorise using an unselected source.
3. A preview may make two model requests: one for up to three short English search phrases when stock is enabled or the library is large, and one for the editorial plan. Up to six stock searches are possible. Search and thumbnail collection have time and size limits. An unavailable provider is reported; another available provider can still supply photos.
4. The model receives at most 16 numbered image previews, not file paths or attachment IDs. It can propose a visual motif, split quotations, deliberate dissolves or a word-only pause. The server resolves only known frame IDs and passage IDs. Review the result as an illustration, not evidence of a real event or identity.
5. **Back to text** retains one preview in editor memory. Leave the headline and article unchanged, choose another source, and preview again. **Compare previews** lets you jump by chapter, then **Use this version** returns to the normal review. Switching does not call the model. Changing the copy, forgetting the preview or leaving the editor clears the comparison.

## Data and approval

- AI preview sends article text, title, optional planning direction and eligible image previews to OpenAI. Planning requests set `store: false`. Provider costs and retention policies still apply. Use only material suitable for those services.
- Library search includes unattached media, but skips attachments an editor cannot edit and those attached to non-public or password-protected posts. Use the `rse_allow_cinematic_attachment` filter (boolean, attachment ID) to exclude sensitive collections.
- Enabled stock services receive the model's search phrases, not the complete article. Avoid sensitive material. The editor's browser loads the selected CDN images for review. Stock approval tokens are held in per-user WordPress transients for up to an hour. Re-preview expired selections.
- In new Gutenberg compositions, approval imports [Pexels](https://www.pexels.com/api/documentation/) images and confirms [Unsplash](https://help.unsplash.com/en/articles/2511245-unsplash-api-guidelines) selection via its download endpoint. Unsplash images retain their CDN URLs and photographer profile links; readers' browsers request them from Unsplash. Check rights, credits, alt text, framing and site privacy requirements before publishing.
- Reusable shortcode stories have their own media queue. These controls do not retroactively modify their media or rewrite existing posts.
