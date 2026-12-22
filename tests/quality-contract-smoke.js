"use strict";

const fs = require("fs");
const path = require("path");

const root = path.join(__dirname, "..");
const read = (file) => fs.readFileSync(path.join(root, file), "utf8");
const planner = read("includes/AI/StoryPlanner.php");
const renderer = read("includes/Renderer/ModuleRenderer.php");
const editor = read("includes/Admin/StoryEditorPage.php");
const mediaBrief = read("includes/Media/MediaBrief.php");
const mediaQueue = read("includes/Admin/MediaQueuePage.php");
const css = read("assets/css/storyengine.css");
const promptBuilder = read("includes/AI/PromptBuilder.php");
const moduleCatalog = read("includes/Renderer/ModuleCatalog.php");

const checks = [
	[planner.includes("array( 'stat', 'metric', 'number' )"), "planner must normalize metric aliases"],
	[renderer.includes("array( 'value', 'stat', 'metric', 'number' )"), "renderer must support saved legacy metric aliases"],
	[renderer.includes("source qualification required"), "renderer must suppress leaked production notes"],
	[planner.includes("limit_feature_modules( $features, 8 )"), "planner must cap feature density"],
	[planner.includes("rse-source-scenario"), "planner must group complete editorial scenarios"],
	[editor.includes("StoryQuality::audit( $schema, true )"), "publishing must use the quality audit"],
	[editor.includes("Publication quality checks failed"), "publish action must reject failed quality checks"],
	[editor.includes("approve_story_build"), "a structurally sound feature build needs one explicit approval action"],
	[mediaBrief.includes("heroatmosphere"), "stock search must remove leaked planner role jargon"],
	[mediaQueue.includes("MediaBrief::stock_query"), "media review must use shared human stock-query normalization"],
	[mediaQueue.includes("This is a stock-only visual"), "stock-only briefs must not lead editors back into image generation"],
	[css.includes(".rse-story[data-rse-treatment] .rse-module--horizontal-scrolly.rse-surface--paper"), "scrolly surface fix must apply to every treatment"],
	[css.includes(".rse-layout--media-break-wide"), "long source prose must support an inline image break"],
	[css.includes(".rse-module--cta-band.rse-module--has-backdrop"), "CTA photography must be able to fill the outer section"],
	[renderer.includes("rse-module--source-references"), "source and reference sections must expose a stable styling hook"],
	[css.includes(".rse-module--source-references .rse-source-section__body a"), "source reference links must have a legible interactive treatment"],
	[renderer.includes("rse-module--information-backdrop"), "comparison and framework modules must support an optional full-width backdrop"],
	[css.includes(".rse-module--information-backdrop.rse-backdrop--dark::before"), "information backdrops must provide a dark legibility veil"],
	[css.includes(".rse-module--information-backdrop.rse-backdrop--light::before"), "information backdrops must provide a light legibility veil"],
	[promptBuilder.includes("must not create external media assets by default"), "native information modules must remain image-free by default"],
	[promptBuilder.includes("one non-consecutive comparison_split or framework_cards scene may earn"), "the planner must allow one earned information-design backdrop"],
	[moduleCatalog.includes("'backdrop_tone'"), "the module catalog must expose optional backdrop controls"],
];

for (const [passed, message] of checks) {
	if (!passed) {
		throw new Error(message);
	}
}

const genericPaper = css.lastIndexOf("\n.rse-surface--paper {");
const scrollyRepair = css.lastIndexOf(".rse-story[data-rse-treatment] .rse-module--horizontal-scrolly.rse-surface--paper");
if (scrollyRepair <= genericPaper) {
	throw new Error("scrolly repair must follow the generic paper override in the cascade");
}

const diagramNodeBefore = css.match(/\.rse-diagram__node::before\s*\{([\s\S]*?)\}/g);
const stageLabelRule = diagramNodeBefore && diagramNodeBefore.find((rule) => rule.includes('content: "Stage "'));
if (!stageLabelRule || !stageLabelRule.includes("right: auto;") || !stageLabelRule.includes("bottom: auto;")) {
	throw new Error("diagram stage labels must reset the earlier full-width inset before becoming pills");
}

process.stdout.write("Quality contract smoke test passed.\n");
