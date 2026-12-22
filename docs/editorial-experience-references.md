# Editorial Experience References

These notes anchor the StoryEngine visual direction in proven editorial patterns rather than generic page-builder sections.

## References Reviewed

- UCL / Portico, "The Library of Lost Maps" - serious magazine feature with print/listen modes, full-width archival imagery, captions, and scroll-triggered text moments. Reference: https://magazine.ucl.ac.uk/autumn-2025/portico-magazine-autumn-2025-ucl/features/the-library-of-lost-maps-portico-magazine-ucl/
- U.S. Department of State, "America in Brushstrokes" - visual chapter rhythm: a place, an artwork, a short passage, then a new visual world. Reference: https://stories.state.gov/american-landscapes/
- Shorthand, "Scrollytelling examples" - useful patterns for abstract ideas: data visualisation, scroll-rotating diagrams, construction/layer reveals, and minimalist civic explainers. Reference: https://shorthand.com/the-craft/scrollytelling-examples/index.html
- Amazon News delivery station feature - a systems/process story where the reader scrolls through layers of construction, supported by videos, short explainers, and icons. Reference via Shorthand: https://shorthand.com/the-craft/scrollytelling-examples/index.html
- EU "How laws are made" - restrained government-communications approach: plain background, line, icons, brief text steps, and no visual overload. Reference via Shorthand: https://shorthand.com/the-craft/scrollytelling-examples/index.html
- Awwwards scrolling gallery - useful for motion inspiration, with the important warning that horizontal scrolling works for portfolios/galleries but not for text-driven sites. Reference: https://www.awwwards.com/websites/scrolling/

## StoryEngine Direction

- Start editorial, not decorative. A strong hero, standfirst, and chapter rhythm should make the story feel authored before any motion appears.
- Use full-width visual pauses for scale, evidence, or emotional reset. Avoid image slots that exist only to fill space.
- Treat horizontal scrolly as a module, not the whole reading mode. It is best for timelines, galleries, comparisons, and process layers.
- Use systems visuals for B2B ideas: layered assurance, readiness, proof, risk, controls, outcomes, and evidence trails.
- Keep a minimalist explainer style available for service and public-sector content: line, icon, short step, proof point.
- Make all stock and AI imagery pass through approval metadata before rendering publicly.

## Image And Attribution Policy

- Unsplash assets should use the image URLs returned by the API and preserve the photographer name, photographer URL, Unsplash source URL, and download tracking URL.
- When an Unsplash asset is selected or imported, StoryEngine should request the `download_location` URL so Unsplash can track API use.
- Unsplash visible attribution should be linked as: Photo by [photographer] on [Unsplash], with `utm_source=refresh_storyengine&utm_medium=referral` on both links.
- Pexels attribution is not handled with the same mandatory wording, but StoryEngine should still preserve and render creator/source links where available.
- Generated images need prompt metadata, provider metadata, and approval status. They should not imitate real people, brands, logos, or factual documentary scenes without explicit editorial review.
