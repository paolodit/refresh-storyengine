/* Turn the server's reading plan into ordinary editable core blocks. */
(function (wp) {
	"use strict";
	const { createBlock, getBlockType } = wp.blocks;
	const { escapeHTML: escape } = wp.escapeHtml;
	const { __, sprintf } = wp.i18n;
	const block = (name, attrs, children) => {
		if (!getBlockType("core/" + name)) {
			throw new Error(sprintf(__("This editor needs the WordPress %s block enabled.", "refresh-storyengine"), name));
		}
		return createBlock("core/" + name, attrs, children);
	};
	const group = (className, children, attrs = {}) => block("group", { className, ...attrs }, children);
	const para = (content, className) => block("paragraph", { content, className });
	const heading = (content, level, className, anchor) => block("heading", { content, level, className, anchor });
	const photo = (media, className) => block("image", {
		id: media.id, url: media.url, alt: media.alt || "", sizeSlug: "full", linkDestination: "none", className
	});
	const parse = html => new DOMParser().parseFromString(html, "text/html").body;
	const text = part => parse(part.html).querySelector("h3,h4,h5,p").innerHTML;

	function sourceBlock(part, role) {
		const doc = parse(part.html);
		const copy = doc.querySelector("p")?.innerHTML;
		switch (part.type) {
			case "table": {
				const rows = selector => Array.from(doc.querySelectorAll(selector + " tr"), row => ({
					cells: Array.from(row.cells, cell => ({
						content: cell.innerHTML, tag: cell.localName, scope: cell.getAttribute("scope") || undefined
					}))
				}));
				return block("table", { head: rows("thead"), body: rows("tbody"), hasFixedLayout: false, className: "rse-comparison" });
			}
			case "list": {
				const ordered = !!doc.querySelector("ol");
				const start = ordered ? parseInt(part.text, 10) : 1;
				return block("list", { ordered, start: start === 1 ? undefined : start, className: "rse-list" },
					Array.from(doc.querySelectorAll("li"), li => block("list-item", { content: li.innerHTML })));
			}
			case "quote": {
				const cite = doc.querySelector("cite");
				return cite ? block("pullquote", { value: copy, citation: cite.innerHTML, className: "rse-voice" })
					: para(copy, "rse-focus");
			}
			case "byline":
				return para(copy, "rse-byline");
			case "heading":
				return heading(text(part), Math.max(2, part.level), "rse-subhead");
			default:
				return para(copy, "rse-" + (role || "copy"));
		}
	}

	function contents(chapters) {
		if (chapters.length < 3 || !getBlockType("core/details")) return null;
		const links = chapters.map(({ label, anchor }) =>
			para('<a href="#' + anchor + '">' + escape(label) + "</a>", "rse-entry"));
		return block("details", { summary: __("In this article", "refresh-storyengine"), className: "rse-contents" }, links);
	}

	// A run of short subheads and explanations reads as a set, in source order.
	function collectSet(parts, start, decisions, photos, layouts = {}) {
		let end = start;
		const items = [];
		while (parts[end]?.level === 3 && parts[end + 1]?.type === "paragraph" &&
			parts[end + 1].text.length < 480 && !decisions.has(parts[end + 1].id) &&
			!photos[parts[end].id] && !photos[parts[end + 1].id] && !layouts[parts[end + 1].id]) {
			items.push(group("rse-point", [sourceBlock(parts[end]), sourceBlock(parts[end + 1])]));
			end += 2;
		}
		if (items.length < 2) return null;
		return { end, set: group("rse-sequence", items) };
	}

	// The film is still a set of core blocks. Motion never supplies a word of copy.
	function filmMedia(still, video, end, crop) {
		const layers = [];
		const framing = ["left","centre","right"].includes(crop) ? " rse-frame-" + crop : "";
		if (still) layers.push(photo(still, "rse-still" + framing));
		if (video && still && getBlockType("core/video")) {
			layers.push(block("video", {
				id: video.id, src: video.url, poster: still.url, preload: "none",
				controls: false, autoplay: false, muted: true, loop: true, playsInline: true, className: "rse-loop" + framing
			}));
		}
		if (end) layers.push(photo(end, "rse-dissolve"));
		return group("rse-screen", layers);
	}

	// Emphasise an exact word, never insert a new claim or an inferred caption.
	function filmTitle(title, accent) {
		const word = accent === "" ? "" : accent && title.includes(accent) ? accent :
			(title.match(/[\p{L}\p{M}]{5,}/gu) || []).sort((a,b) => b.length - a.length)[0];
		if (!word) return escape(title);
		const at = title.indexOf(word);
		return escape(title.slice(0, at)) + "<em>" + escape(word) + "</em>" + escape(title.slice(at + word.length));
	}

	function film(plan, settings, rows, chapters, align, palette) {
		const { cover, photos = {}, videos = {}, dissolves = {}, layouts = {}, showTitle = true,
			brand, accent, motion = true, mobileVideo = false, crops = {} } = settings;
		const shots = [];
		const folio = sprintf(__("%d min read", "refresh-storyengine"), plan.minutes);
		const opening = [para(escape(brand || __("Essay", "refresh-storyengine")), "rse-imprint"), para(folio, "rse-duration")];
		if (showTitle && plan.title) {
			const size = plan.title.length > 75 ? " rse-long" : plan.title.length > 44 ? " rse-medium" : "";
			opening.push(heading(filmTitle(plan.title, accent), 1, "rse-film-title" + size));
		}
		if (plan.deck) opening.push(para(text({html:plan.deck}), "rse-film-deck"));
		const intro = [group("rse-film-opening", opening)];
		const isProse = row => row && row.part.type === "paragraph" && !photos[row.part.id] && !layouts[row.part.id] && !row.treatment;
		const richOpening = opening.length > 2 || cover;
		if (richOpening && plan.words > 110 && isProse(rows[0])) {
			const words = [rows.shift().node];
			if (isProse(rows[0]) && rows[0].part.text.length < 125) words.push(rows.shift().node);
			intro.push(group("rse-beat rse-first-words", words));
		}
		const mast = [group("rse-reel", intro)];
		if (cover) mast.unshift(filmMedia(cover, videos.cover, dissolves.cover, crops.cover));
		shots.push(group("rse-shot rse-prologue" + (!richOpening ? " rse-small-opening" : ""), mast));
		const index = contents(chapters);
		if (index) shots.push(index);

		let spoken = 0;
		for (let i = 0; i < rows.length; ++i) {
			const {node, part, treatment} = rows[i];
			const id = part.id;
			const still = photos[id];
			const voice = part.type === "quote";
			const scene = still ? layouts[id] || (voice ? "portrait" : "backdrop") :
				layouts[id] === "hold" ? "hold" : treatment;
			const take = () => rows[++i].node;
			if (scene === "plate" && still) {
				shots.push(node, photo(still, "rse-plate"));
			} else if (scene === "portrait" && still) {
				const script = [node];
				while (!voice && script.length < 5 && isProse(rows[i+1])) script.push(take());
				shots.push(group("rse-interview" + (spoken++ % 2 ? " rse-reverse" : ""), [
					filmMedia(still,videos[id],null,crops[id]), group("rse-interview-copy", script)
				]));
			} else if (scene === "backdrop" && still || scene === "hold") {
				const frames = [];
				const first = [node];
				if (part.level && isProse(rows[i+1])) first.push(take());
				frames.push(group("rse-beat", first));
				if (!voice && scene !== "hold" && isProse(rows[i+1])) {
					const second = [take()];
					if (isProse(rows[i+1]) && rows[i+1].part.text.length < 155) second.push(take());
					frames.push(group("rse-beat rse-answer", second));
				}
				const shot = [group("rse-reel", frames)];
				if (still) shot.unshift(filmMedia(still, videos[id], dissolves[id], crops[id]));
				shots.push(group("rse-shot" + (still ? "" : " rse-type-shot"), shot));
			} else if (voice) {
				shots.push(group("rse-spoken" + (spoken++ % 2 ? " rse-spoken-light" : ""), [node]));
			} else if (scene === "focus") {
				shots.push(group("rse-emphasis", [node]));
			} else {
				shots.push(node);
			}
		}
		const classes = ["rse-edition", "rse-edition-" + palette, "rse-film"];
		if (!motion) classes.push("rse-static");
		if (mobileVideo) classes.push("rse-mobile-video");
		return group(classes.join(" "), shots, {align: align || undefined});
	}

	// Fill the same controls an editor can use. Keep explicit replacements, including
	// nulls (intentional removals). No story-specific anchors or external lookups.
	function applyFrames(plan, settings = {}) {
		const next = { ...settings };
		for (const field of ["photos", "layouts", "crops", "dissolves"]) next[field] = { ...settings[field] };
		for (const [id,frame] of Object.entries(plan.frames || {})) {
			if (!frame.photo?.url || id !== "cover" && !plan.parts.some(part => part.id === id)) continue;
			if (id === "cover" ? next.cover !== undefined : next.photos[id] !== undefined || next.layouts[id] === "hold") continue;
			if (id === "cover") next.cover = frame.photo;
			else next.photos[id] = frame.photo;
			next.layouts[id] = frame.layout;
			next.crops[id] = frame.crop;
			next.dissolves[id] = frame.dissolve;
		}
		return next;
	}

	// Use article order, not the order in which the editor changed the frames.
	function sequence(settings, parts) {
		const { cover, photos = {}, layouts = {}, dissolves = {} } = settings;
		const rows = parts || Object.keys(photos).map(id => ({id}));
		return [{id:"cover"}, ...rows].flatMap(({id,type}) => {
			const photo = id === "cover" ? cover : photos[id];
			if (!photo) return [];
			const layout = layouts[id] || (type === "quote" ? "portrait" : "backdrop");
			const dissolve = settings.treatment === "cinematic" && layout === "backdrop" ? dissolves[id] : null;
			return [{id, photo, dissolve}];
		});
	}

	function includedMedia(settings, parts) {
		const images = new Map();
		for (const {photo, dissolve} of sequence(settings, parts)) {
			images.set(photo.url, photo);
			if (dissolve) images.set(dissolve.url, dissolve);
		}
		return Array.from(images.values());
	}

	function compose(plan, settings = {}) {
		if (plan.frames && Object.keys(plan.frames).length) {
			settings = applyFrames(plan, { treatment:"cinematic", ...settings });
		}
		const { cover, photos = {}, showTitle = true, omit = [], prefix = "rse", align = "full", palette = "paper" } = settings;
		const decisions = new Map(plan.choices.filter(item => !omit.includes(item.id)).map(item => [item.id, item]));
		const chapters = [];
		const flow = [];
		const cinematic = settings.treatment === "cinematic";
		let lead = true;
		const parts = plan.parts;
		const addChapter = (content, label) => {
			const anchor = "section-" + prefix.replace(/[^a-z0-9-]/gi, "") + "-" + (chapters.length + 1);
			chapters.push({ label, anchor });
			return heading(content, 2, "rse-chapter", anchor);
		};
		for (let i = 0; i < parts.length; ++i) {
			const part = parts[i];
			const choice = decisions.get(part.id);
			if (choice?.role === "chapter") {
				const node = addChapter(escape(choice.heading), choice.heading);
				flow.push(cinematic ? { node, part: { level: 2 } } : node);
			}
			let node;
			if (part.level === 3) {
				const sequence = collectSet(parts, i, decisions, photos, cinematic ? settings.layouts : undefined);
				if (sequence) {
					flow.push(cinematic ? { node: sequence.set, part } : sequence.set);
					i = sequence.end - 1;
					continue;
				}
			}
			if (part.level === 1 || part.level === 2) {
				node = addChapter(text(part), parse(part.html).textContent);
			} else {
				const opening = lead && part.type === "paragraph";
				// Keep abbreviations such as AI together. Reserve drop caps for prose.
				const leadClass = /^\p{Lu}\p{Ll}/u.test(part.text) && part.text.length > 80 ? "lead rse-drop" : "lead";
				const accent = ["focus", "turn"].includes(choice?.role) ? choice.role :
					!cinematic && choice?.role === "hold" ? "focus" : "copy";
				node = sourceBlock(part, opening ? leadClass : accent);
				if (opening) lead = false;
			}
			if (cinematic) flow.push({node, part, treatment: choice?.role});
			else {
				flow.push(node);
				if (photos[part.id]) flow.push(photo(photos[part.id], "rse-plate"));
			}
		}
		const credits = includedMedia(settings, parts).filter(image => image.credit).map(image => {
			if (image.provider === "unsplash" && image.creator && /^https:\/\/unsplash\.com\/@/i.test(image.profile) &&
				/^https:\/\/unsplash\.com\//i.test(image.providerLink)) {
				const link = (url, text) => '<a href="' + wp.escapeHtml.escapeAttribute(url) + '">' + escape(text) + '</a>';
				return sprintf(__("Photo by %1$s on %2$s", "refresh-storyengine"),
					link(image.profile, image.creator), link(image.providerLink, "Unsplash"));
			}
			const label = escape(image.credit);
			return /^https:\/\//i.test(image.source || "") ?
				'<a href="' + wp.escapeHtml.escapeAttribute(image.source) + '">' + label + '</a>' : label;
		});
		if (credits.length) {
			const node = para(credits.join(" · "), "rse-photo-credits");
			flow.push(cinematic ? {node,part:{type:"credits"}} : node);
		}
		if (cinematic) return film(plan, settings, flow, chapters, align, palette);
		const folio = sprintf(__("%d min read", "refresh-storyengine"), plan.minutes);
		const opener = [para(folio, "rse-folio")];
		if (showTitle && plan.title) opener.push(heading(escape(plan.title), 1, "rse-headline"));
		if (plan.deck) opener.push(para(text({ html: plan.deck }), "rse-deck"));
		const front = [group("rse-title-page", opener)];
		if (cover) front.push(photo(cover, "rse-cover-photo"));
		const simple = opener.length === 1;
		const coverClass = "rse-cover" + (cover ? " rse-illustrated" : "") + (simple ? " rse-compact" : "");
		const body = [group(coverClass, front), contents(chapters), ...flow].filter(Boolean);
		return group("rse-edition rse-edition-" + palette, body, { align: align || undefined });
	}

	window.RefreshEdition = { compose, applyFrames, includedMedia, sequence };
})(window.wp);
