# Connect StoryEngine

[Quick start](../README.md) · [Photography and data flow](photography.md) · [REST and schema](reference.md)

## Choose where the article lives

| If you need… | Use | Edit later in |
| --- | --- | --- |
| One feature, owned by one post | **Refresh Story → Insert editable blocks** | The WordPress post editor |
| A single story in several places | **Refresh Story → Use a reusable StoryEngine story instead** or `[refresh_story id="123"]` | The StoryEngine library |

Replace `123` with the story ID, not the host page ID. Publish the linked story as well as the page when it is ready. Check the page signed out. An independent article does not stay connected to its composer; its words and images remain editable even if StoryEngine is deactivated. Keep the plugin active for its typography, motion and linked stories.

**Theme fit.** Start with a full-width page template. If a heading appears twice, disable **Include headline**. If a background will not stick, look for an ancestor with scrolling overflow. The native reader is scoped to `.rse-edition`. Linked stories use `.rse-story` and mounted pages get `rse-story-mounted` on the body.

## Start without services

Use **Preview locally** and select photographs by hand. This path needs no API credentials. To check the whole experience offline, use the [fictional edition](demo/README.md). WordPress hosting, theme and other plugins may have their own network behaviour.

## Add only the providers you need

Use **StoryEngine → Settings**. Prefer injecting credentials from your hosting environment into `wp-config.php` outside this repository. If a constant is defined, it overrides the corresponding saved option. Do not commit credentials or put keys in a post, shortcode or client-side script.

| Integration | Server constant | What to enable and check |
| --- | --- | --- |
| OpenAI | `RSE_OPENAI_API_KEY` | Enable planning and choose a supported text model. For photo selection, use one with image input and structured output. Image generation is a separate opt-in. |
| Pexels | `RSE_PEXELS_API_KEY` | Enable search and stock photography for Cinematic previews. Approving a selected photo imports it. |
| Unsplash | `RSE_UNSPLASH_ACCESS_KEY` | Use the Access Key, not the Secret Key. Enable search and stock previews. Approved photos retain CDN URLs and credits. |
| Magnific | `RSE_MAGNIFIC_API_KEY` | Optional enhancement for reusable-story media. Check the job result and imported attachment before publishing. |

For example, if your host already provides the named environment variable:

```php
if ( getenv( 'RSE_OPENAI_API_KEY' ) ) {
    define( 'RSE_OPENAI_API_KEY', getenv( 'RSE_OPENAI_API_KEY' ) );
}
```

Test each enabled connection in Settings, then reload the editor. Test calls and generation may incur charges. Before **Preview with AI**, review what leaves WordPress: article text, title, direction and up to 16 thumbnails may go to OpenAI. Stock search sends search phrases to configured providers. Readers may contact the Unsplash CDN. [Full selection and approval rules →](photography.md)

### Keep a media collection out of automatic selection

Unattached images can qualify. To allow only attachments explicitly marked as suitable for automatic photo planning, use a site-specific plugin:

```php
add_filter( 'rse_allow_cinematic_attachment', static function ( $allowed, $id ) {
    return $allowed && '1' === get_post_meta( $id, '_approved_for_illustration', true );
}, 10, 2 );
```

This example initially excludes every attachment without that custom field. It governs automatic candidates, not manual insertions or access to media files. Test with synthetic media before enabling the integration. Keep the default `manage_options` capability unless you have reviewed the responsibilities of both the `stories` and `settings` contexts of `rse_required_capability`.

## Operational checks

- **No stock results:** verify the provider test, stock toggle and selected source. Stock only will not silently search your library. If an approval expires, create a fresh preview.
- **No composer:** check permissions and block availability. Media operations also need upload permissions.
- **A video stays still:** check the motion setting, reader preferences and mobile playback settings. Supply a poster and keep all essential information in text.
- **Moving between sites:** use the [story transfer workflow](editor.md#moving-a-story-between-sites) for reusable stories. Do not copy internal attachment IDs between sites.
