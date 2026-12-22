# The Last Light

*For forty winters, Mara kept the light at Skerry Sound. Tonight she is teaching me how to turn it off.*

[Download the film · 36s · 4.6 MB](https://github.com/paolodit/refresh-storyengine/raw/main/docs/demo/the-last-light.mp4) · [Read the manuscript](the-last-light.md) · [Back to StoryEngine](../../README.md)

![The narrator describes a prism of light on their hands over a close-up of the glass.](lantern.jpg)

## Read it offline

Download and unpack the [source archive](https://github.com/paolodit/refresh-storyengine/archive/refs/heads/main.zip), then open `docs/demo/index.html` in a browser. Keep the folders together: the page references the plugin’s local styles, fonts and motion script. No WordPress installation or key is needed. Try **Begin reading**, **Chapters** and **Pause motion**. The manuscript above is the text alternative to the silent film.

## Recreate the edit in WordPress

1. On a test site, put [the island](skerry.webp), [the lens](lens.webp) and [Mara](mara.webp) in the Media Library. Copy the **raw** [Markdown](the-last-light.md), including the heading marks and both quotation lines.
2. Add **Refresh Story** to an empty post. Paste the manuscript. Choose **Cinematic → Preview locally**. Use **Full** width and **Ink & paper**. Set **Publication** to *Soundings / Fiction* and emphasise *Light*. If the theme displays the title, hide it in your template or turn off **Include headline**.
3. Set the opening image and use **Direct a scene** for the remaining choices. The point of the second image is to take us inside the light just as the narrator does.

| Passage | Choice | What the reader sees |
| --- | --- | --- |
| Cover | Island · keep right | The lantern stays in frame on a phone. |
| 02. What the glass remembers | Island backdrop · dissolve to lens | The distant white light breaks into colour. |
| “The kitchens.” | Split interview · Mara, centred | The speaker looks towards her words. |
| “For a moment…” and “Twice.” | Words alone, one screen each | The image disappears when the light goes out. |

4. Check **Phone view**, then **Insert editable blocks**. Save as a draft. Reopen the post, change one sentence, and preview the actual theme.

<p align="center"><img src="phone.jpg" width="300" alt="Phone preview: the lantern sits above the headline with the reading controls below."></p>

![Mara’s interview: her portrait opposite the quotation and attribution.](interview.jpg)

## What was captured

The setting, narrator and keeper are fictional. All three illustrations were generated specifically for this example. The layout uses **local** planning and manual media choices; this is not a claim about the output of an automatic stock search.

The reader is the serialized output of the StoryEngine 0.12 series in a minimal HTML page. The WordPress 7.2 block parser read back 49 valid core blocks, retaining all 16 body passages in order. The editor screenshot shows the plugin’s reading-preview component in an isolated WordPress test harness. The film is an edited scroll through the same reader, with no audio or added interface.

| Film | Scene |
| --- | --- |
| 00:00 | The lighthouse cover gives way to the opening lines. |
| 00:09 | A chapter dissolves from the island to the lantern. |
| 00:19 | The keeper answers in a split interview. |
| 00:27 | A dark screen holds the final exchange. |

Made with ❤️ by Refresh Creative & TwoGuysOneCat
