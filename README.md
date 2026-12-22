<h1 align="center">Refresh StoryEngine</h1>

<p align="center"><strong>Cinematic storytelling for WordPress</strong><br>
Turn a draft into a scroll-led feature. Keep the words in editable Gutenberg blocks.</p>

<p align="center">
  <a href="https://github.com/paolodit/refresh-storyengine/actions/workflows/checks.yml"><img src="https://github.com/paolodit/refresh-storyengine/actions/workflows/checks.yml/badge.svg?branch=main" alt="Plugin checks"></a>
</p>

[![The Last Light. A lighthouse cuts through the mist over a stormy sea. Download the 36-second reader film.](docs/demo/cover.jpg)](https://github.com/paolodit/refresh-storyengine/raw/main/docs/demo/the-last-light.mp4)

<p align="center">
  <a href="https://github.com/paolodit/refresh-storyengine/raw/main/docs/demo/the-last-light.mp4"><strong>▶ Download film</strong> · 36s</a> &nbsp; · &nbsp;
  <a href="docs/demo/README.md"><strong>Try the offline story</strong></a> &nbsp; · &nbsp;
  <a href="https://github.com/paolodit/refresh-storyengine/releases/download/v0.12.1/refresh-storyengine-0.12.1.zip"><strong>Download plugin ZIP</strong></a> &nbsp; · &nbsp;
  <a href="docs/editor.md">Editor’s guide</a>
</p>

## Give the story a rhythm

In *The Last Light*, the reader sees the beam from across the water. Scroll into the lantern room and the distant light dissolves into rings of glass. When the keeper starts talking, the photograph moves to one side. When the light goes out, only the words remain.

![A split interview. Mara looks towards her words: “The kitchens. All those little yellow squares coming on across the water. You could tell who was up with a baby.”](docs/demo/interview.jpg)

The example is fictional. We made it with **Preview locally**, three original AI-generated illustrations and the same scene controls available in the editor. [Read the manuscript and recreate each scene →](docs/demo/README.md)

## From draft to WordPress

1. **Paste the article.** Add **Refresh Story** to a post. Start with **Cinematic** or choose **Paper** for a quieter reading experience.
2. **Preview locally or ask for direction.** Local layout needs no API key. Optional AI planning works from existing passages. It can choose where to pause, which pictures to pair and when to bring an image back. Compare two previews by chapter before picking one.
3. **Direct the details.** Adjust a crop, give one sentence the whole screen or add a silent video loop. Check **Phone view** and the real theme. Readers can pause motion.
4. **Insert editable blocks.** The composer becomes a group of ordinary WordPress blocks. Save a draft, revisit a sentence, publish when ready.

![WordPress reading preview with Cinematic, motion, colour, width, headline and framing controls beside the story.](docs/demo/editor.jpg)

| Choose | When you want |
| --- | --- |
| **Gutenberg** | One post you can edit directly. The content remains editable without the plugin; cinematic styling and motion need it active. |
| **Shortcode** | One reusable story in several places. Place `[refresh_story id="123"]` using your story ID and update the original in StoryEngine. |

## Installation

Version: `0.12.1` · WordPress 6.2+ · PHP 7.4+ · No page builder required

1. Download [refresh-storyengine-0.12.1.zip](https://github.com/paolodit/refresh-storyengine/releases/download/v0.12.1/refresh-storyengine-0.12.1.zip) from the [GitHub release](https://github.com/paolodit/refresh-storyengine/releases/tag/v0.12.1), or [build locally](CONTRIBUTING.md).
2. In WordPress, choose **Plugins → Add New → Upload Plugin**. Upload the plugin ZIP and activate **Refresh StoryEngine**. The GitHub source archive is for development and the offline demo.
3. On a test site, add **Refresh Story** and paste [the sample text](docs/demo/the-last-light.md). Choose **Preview locally**. For full-bleed imagery, use a full-width template.

## Photography and privacy

Choose Media Library, stock only, or both. **Preview with AI** can send the manuscript, editorial direction and eligible thumbnails to OpenAI. Stock providers receive search terms. Approving a Pexels selection imports the image; Unsplash images stay linked to the provider. Review credits, rights and the material you share before enabling services.

[Connect services and control media access](docs/integrations.md) · [Photography and data flow](docs/photography.md) · [Report a security concern privately](SECURITY.md)

## Field notes

- [Editor’s guide](docs/editor.md) — directing scenes, reusable stories, transfer and upgrades.
- [Film, phone view and shot list](docs/demo/README.md) — the example from manuscript to reader.
- [Developer reference](docs/reference.md) — story schema, supported modules and REST routes.
- [Contributing and builds](CONTRIBUTING.md) · [Release notes](CHANGELOG.md) · [Third-party notices](THIRD-PARTY.md)

This repository is public. No open-source licence is declared for the plugin code. Bundled third-party files retain their own licences.

---

<p align="center">Made with ❤️ by Refresh Creative &amp; TwoGuysOneCat</p>
