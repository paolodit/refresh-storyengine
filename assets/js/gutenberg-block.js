(function (wp, config) {
	"use strict";
	const { createElement: h, useState, useMemo, Fragment } = wp.element;
	const { InspectorControls, MediaUpload, MediaUploadCheck, useBlockProps } = wp.blockEditor;
	const { PanelBody, Button, TextControl, TextareaControl, CheckboxControl, SelectControl, Notice, Modal, Spinner } = wp.components;
	const { __, sprintf } = wp.i18n;
	const { serialize } = wp.blocks;
	const ServerRender = wp.serverSideRender.ServerSideRender || wp.serverSideRender.default || wp.serverSideRender;
	const button = (label, onClick, variant = "secondary", disabled = false) =>
		h(Button, { variant, onClick, disabled, type: "button" }, label);
	const action = (label, href) => h(Button, { variant: "link", href, target: "_blank", rel: "noopener" }, label);
	const option = (label, value) => ({ label, value });
	const t = message => __(message, "refresh-storyengine");
	const sourceLabels = {library:t("Media Library only"), mixed:t("Media Library + stock"), stock:t("Stock only")};
	const providerLabel = key => ({wordpress:t("Media Library"),pexels:"Pexels",unsplash:"Unsplash"})[key] || t("Media Library");
	const previewLabel = plan => sourceLabels[plan.photography?.mode] || (plan.ai ? t("AI layout") : t("Local preview"));

	function picture(value, onChange, label, type = "image") {
		const video = type === "video";
		return h(MediaUploadCheck, null, h("div", { className: "rse-compose-actions" },
			value && (video ? h("small", null, value.name || t("Video selected")) : h("img", { src: value.url, alt: "", width: 60 })),
			h(MediaUpload, {
				allowedTypes: [type], value: value?.id,
				onSelect: media => media?.url && onChange({ id: media.id, url: media.url, alt: media.alt || "", name: media.filename }),
				render: ({ open }) => button(value ? (video ? t("Replace video") : t("Replace image")) : label, open)
			}),
			value && button(video ? t("Remove video") : t("Remove image"), () => onChange(null), "tertiary")
		));
	}

	function renderPreview(plan, settings, chapter = "") {
		if (!plan) return null;
		try {
			const block = window.RefreshEdition.compose(plan, settings);
			const cinematic = settings.treatment === "cinematic" && config.cinema;
			const shots = plan.parts.filter(p => settings.photos[p.id]);
			const scene = shots.findIndex(p => p.id === settings.previewId);
			const target = scene < 0 ? -1 : scene;
			const script = (cinematic || chapter) && config.cinema ? '<script src="' + wp.escapeHtml.escapeAttribute(config.cinema) +
				'" data-chapter="' + wp.escapeHtml.escapeAttribute(chapter) +
				'" data-screen="' + target + '" data-preview="' + wp.escapeHtml.escapeAttribute(settings.previewId || "") + '"></script>' : "";
			const srcDoc = '<!doctype html><html><head><meta charset="utf-8"><style>body{margin:0}</style>' +
				'<link rel="stylesheet" href="' + wp.escapeHtml.escapeAttribute(config.css) + '"></head><body>' +
				serialize([block]) + script + "</body></html>";
			return { block, srcDoc };
		} catch (error) {
			return { error: error.message };
		}
	}

	function Composer({ clientId, attributes, onReplace }) {
		const [body, setBody] = useState("");
		const [title, setTitle] = useState("");
		const [notes, setNotes] = useState("");
		const [busy, setBusy] = useState(false);
		const [error, setError] = useState("");
		const [plan, setPlan] = useState(null);
		const [mobile, setMobile] = useState(false);
		const [passage, setPassage] = useState("");
		const [pictures, setPictures] = useState(!!config.pictures);
		const [source, setSource] = useState(config.stock?.length ? "mixed" : "library");
		const [previous, setPrevious] = useState(null);
		const [comparing, setComparing] = useState(false);
		const [chapter, setChapter] = useState("");
		const [importing, setImporting] = useState(false);
		const [importError, setImportError] = useState("");
		const [settings, setSettings] = useState({
			prefix: clientId.slice(0, 8), palette: "paper", photos: {}, omit: [], showTitle: true,
			treatment: "cinematic", brand: config.brand || t("Essay"), motion: config.motion !== false,
			mobileVideo: !!config.mobileVideo, layouts: {}, videos: {}, dissolves: {}, crops: {},
			align: attributes.align || "full"
		});
		const cinematic = settings.treatment === "cinematic";
		const automatic = cinematic && pictures && !!config.canPlan;
		const change = changes => setSettings(prev => ({ ...prev, ...changes }));
		const compare = comparing && previous && plan;
		const preview = useMemo(() => renderPreview(plan, settings, comparing ? chapter : ""), [plan, settings, comparing, chapter]);
		const earlier = useMemo(() => comparing && previous && renderPreview(previous.plan, previous.settings, chapter),
			[comparing, previous, chapter]);
		const invalidate = () => { setPrevious(null); setComparing(false); setChapter(""); };
		const words = body.trim() ? body.trim().split(/\s+/u).length : 0;
		const postTitle = wp.data.select("core/editor")?.getEditedPostAttribute("title");
		const request = async ai => {
			setBusy(true);
			setError("");
			try {
				const result = await wp.apiFetch({
					path: "/refresh-storyengine/v1/reading-plan", method: "POST",
					data: { article_body: body, title, ai, cinematic, planning_notes: ai ? notes : "",
						...(ai && automatic ? {auto_images:true, photo_source:source} : {}) }
				});
				setPassage("");
				setChapter("");
				setComparing(false);
				setImportError("");
				const fresh = { ...settings, omit: [], previewId: "", showTitle: !postTitle || result.title !== postTitle };
				setSettings(window.RefreshEdition.applyFrames(result, fresh));
				setPlan(result);
			} catch (err) {
				setError(err.message || t("Could not prepare the preview. Your text is still here."));
			} finally {
				setBusy(false);
			}
		};
		const selected = window.RefreshEdition.includedMedia(settings, plan?.parts);
		const pending = selected.filter(image => image.pending);
		const insert = async () => {
			if (importing) return;
			const store = wp.data.select("core/block-editor");
			if (!store.canRemoveBlock(clientId) || !store.canInsertBlockType("core/group", store.getBlockRootClientId(clientId))) {
				setImportError(t("Unlock this block or choose a location that allows groups."));
				return;
			}
			let block = preview.block;
			if (pending.length) {
				setImportError("");
				setImporting(true);
				try {
					const approved = new Map();
					for (const image of pending) {
						const result = await wp.apiFetch({ path:"/refresh-storyengine/v1/edition-photo",
							method:"POST", data:{token:image.pending, approved:true} });
						const linked = image.provider === "unsplash" && result.remote === true && result.url === image.url;
						if (!result.url || (!result.id && !linked)) throw new Error(t("Could not approve a selected photo."));
						approved.set(image.pending, result);
					}
					const replace = image => image?.pending && approved.has(image.pending) ?
						{...image,...approved.get(image.pending),pending:undefined} : image;
					const map = images => Object.fromEntries(Object.entries(images).map(([id,image])=>[id,replace(image)]));
					const next = {...settings, cover:replace(settings.cover), photos:map(settings.photos), dissolves:map(settings.dissolves)};
					block = window.RefreshEdition.compose(plan,next);
				} catch (err) {
					setImportError(err.message || t("Could not import photos. You can replace them and try again."));
					return;
				} finally {
					setImporting(false);
				}
			}
			if (onReplace) onReplace([block]);
			else wp.data.dispatch("core/block-editor").replaceBlock(clientId, [block]);
		};
		const close = () => {
			if (importing) return;
			if (preview?.block) setPrevious({plan, settings:{...settings, previewId:""}});
			setComparing(false);
			// Clear untouched automatic suggestions for a new run, not manual selections.
			const next = {...settings, photos:{...settings.photos}, layouts:{...settings.layouts}, crops:{...settings.crops}, dissolves:{...settings.dissolves}};
			for (const [id,frame] of Object.entries(plan.frames || {})) {
				const image = id === "cover" ? next.cover : next.photos[id];
				if (image !== frame.photo) {
					if (next.dissolves[id] === frame.dissolve) delete next.dissolves[id];
					continue;
				}
				if (id === "cover") delete next.cover;
				else delete next.photos[id];
				delete next.layouts[id];
				delete next.crops[id];
				delete next.dissolves[id];
				delete next.videos[id];
			}
			setSettings(next);
			setPlan(null);
		};
		const edition = () => h(SelectControl, {
			label: t("Reading style"), value: settings.treatment, disabled: busy,
			options: [option(t("Cinematic"), "cinematic"), option(t("Paper"), "paper")],
			onChange: treatment => change({ treatment, previewId: "" })
		});
		const updateScene = (id, edits) => {
			const next = { previewId: id };
			for (const [key, value] of Object.entries(edits)) {
				if (id === "cover" && key === "photos") next.cover = value;
				else next[key] = { ...settings[key], [id]: value };
			}
			change(next);
		};
		const stillPicker = id => picture(id === "cover" ? settings.cover : settings.photos[id],
			photos => updateScene(id, photos ? { photos, layouts: settings.layouts[id] === "hold" ? null : settings.layouts[id] }
				: { photos, layouts:null, videos:null, dissolves:null, crops:null }),
			id === "cover" ? t("Choose a cover") : t("Choose a photograph"));
		const sample = part => part.heading || part.text.replace(/^>\s*/, "").slice(0, 64) + (part.text.length > 64 ? "…" : "");
		const imageRoles = ["photograph", "portrait", "backdrop"];
		const suggested = id => plan.choices.some(p => p.id === id && imageRoles.includes(p.role));
		function directScene(part, reason = "") {
			const id = part?.id || "cover";
			const still = part ? settings.photos[id] : settings.cover;
			const layout = settings.layouts[id] || (part?.type === "quote" ? "portrait" : "backdrop");
			const full = cinematic && still && layout !== "plate";
			return h("div", { key:id, className:"rse-direct" },
				reason && h("p", null, reason),
				stillPicker(id),
				cinematic && !still && part?.type === "paragraph" && !suggested(id) &&
					h(CheckboxControl, { label:t("Full screen, words only"), checked: layout === "hold",
						onChange: value => updateScene(id, {layouts:value ? "hold" : null}) }),
				cinematic && still && part && h(SelectControl, {
					label:t("Layout"), value:layout,
					options:[option(t("Full-screen backdrop"),"backdrop"),option(t("Split interview"),"portrait"),option(t("Inline photograph"),"plate")],
					onChange: layouts => updateScene(id,{layouts})
				}),
				full && h(SelectControl, { label:t("Keep in frame"), value:settings.crops[id] || "",
					options:[option(t("Automatic"),""),option(t("Left"),"left"),option(t("Centre"),"centre"),option(t("Right"),"right")],
					onChange: crops => updateScene(id,{crops}) }),
				full && layout === "backdrop" && h("div", null,
					h("strong", null, t("Dissolve to")),
					picture(settings.dissolves[id], dissolves => updateScene(id,{dissolves}),t("Add second image"))),
				full && config.video && settings.motion && h("div", null,
					h("strong", null, t("Silent loop")),
					picture(settings.videos[id], videos => updateScene(id,{videos}),t("Add background video"),"video"),
					h("small", null, t("The photograph stays in place when video cannot play.")))
			);
		}
		const swap = () => {
			const other = previous;
			setPrevious({plan, settings:{...settings, previewId:""}});
			setSettings({...other.settings, previewId:""});
			setPlan(other.plan);
			setImportError("");
			setPassage("");
			setComparing(false);
		};
		const pane = (label, edition, rendered, accept) =>
			h("section", {className:"rse-comparison-pane"},
				h("div", {className:"rse-review-top"},
					h("strong", null, label + " · " + previewLabel(edition)),
					button(t("Use this version"), accept, "secondary", !rendered?.block)),
				rendered?.error ? h(Notice,{status:"error",isDismissible:false},rendered.error) :
					h("iframe",{title:label, sandbox:"allow-scripts", srcDoc:rendered.srcDoc})
			);
		const comparison = () => h(Fragment,null,
			h("div",{className:"rse-review-top"},
				h(SelectControl,{label:t("Jump both previews to"),value:chapter,onChange:setChapter,
					options:[option(t("Opening"),""), ...plan.parts.filter(p=>p.level===2).map((p,i)=>option(sample(p),String(i+1)))]}),
				button(t("Back to current preview"),()=>setComparing(false))),
			h("div",{className:"rse-comparison"},
				pane(t("Previous"),previous.plan,earlier,swap),
				pane(t("Current"),plan,preview,()=>setComparing(false)))
		);
		const report = plan?.photography;
		const frames = plan ? window.RefreshEdition.sequence(settings, plan.parts) : [];
		const counts = Object.entries(report?.candidates || {}).map(([key,count])=>providerLabel(key)+" "+count);
		const research = report && report.mode !== "none" && h("div",{className:"rse-research"},
			h("strong",null,previewLabel(plan)),
			counts.length > 0 && h("p",null,t("Considered: ") + counts.join(" · ")),
			report.queries?.length > 0 && h("p",null,t("Searched for: ") + report.queries.join(" / ")),
			h("p",null,sprintf(t("%1$d distinct photos · %2$d dissolves"), selected.length, frames.filter(f=>f.dissolve).length))
		);
		const controls = h("div", { className: "rse-compose-actions" },
			button(t("Back to text"), close, "tertiary", importing),
			previous && button(t("Compare previews"), () => { setChapter(""); change({previewId:""}); setComparing(true); }, "secondary", importing),
			button(mobile ? t("Desktop view") : t("Phone view"), () => setMobile(!mobile)),
			button(importing ? t("Approving photos…") : pending.length ? sprintf(t("Approve %d stock photos & insert"),pending.length) :
				t("Insert editable blocks"), insert, "primary", !preview?.block || importing)
		);
		const review = () => h(Modal, {
			title: t("Reading preview"), onRequestClose: close, className: "rse-reading-modal",
			shouldCloseOnClickOutside: false
		},
		h("div", { className: "rse-review-top" },
			h("span", null, (plan.ai ? t("AI editorial pass") : t("Local preview")) + "  /  " +
				sprintf(t("%1$d words · %2$d min read"), plan.words, plan.minutes)), !compare && controls),
		compare ? comparison() :
		h("div", { className: "rse-review" },
			preview.error ? h(Notice, { status: "error", isDismissible: false }, preview.error)
				: h("iframe", { className: mobile ? "is-mobile" : "", title: t("Article"), sandbox: "allow-scripts", srcDoc: preview.srcDoc }),
			h("aside", { inert:importing ? true : undefined },
				importError && h(Notice,{status:"error",isDismissible:false},importError),
				(plan.notices || []).map(note=>h(Notice,{key:note,status:"info",isDismissible:false},note)),
				research,
				!previous && h("p",{className:"rse-compare-tip"},t("Back to text keeps this preview. Try a second version to compare them here.")),
				plan.ai && selected.length > 0 && h("div",{className:"rse-picture-list"},
					h("h3",null,t("Photo sequence")),
					h("p", null, t("Select a frame to review it. Replace or remove it below.")),
					h("div",{className:"rse-frame-strip"},frames.map(({id,photo,dissolve})=>{
						const label = (id==="cover" ? t("Opening") : sample(plan.parts.find(p=>p.id===id))) + " · " + providerLabel(photo.provider);
						return h("button",{key:id,type:"button",title:label,"aria-label":label,
							onClick:()=>change({previewId:id})},
							h("img",{src:photo.url,alt:""}),dissolve && h("img",{src:dissolve.url,alt:""}));
					})),
					pending.length > 0 && h("p",null,t("Approve only the photos you want to use. Pexels imports into Media Library. Unsplash stays hosted on Unsplash.")),
					h("ol",{className:"rse-sources"},selected.map(image=>h("li",{key:image.url},
						image.source ? h("a",{href:image.source,target:"_blank",rel:"noopener noreferrer"},image.credit || providerLabel(image.provider)) :
						image.credit || image.alt || providerLabel(image.provider),
						image.provider==="unsplash" && image.profile && h("a",{href:image.profile,target:"_blank",rel:"noopener noreferrer"},t(" · Profile"))
					)))),
				edition(),
				cinematic && config.motion !== false && h(CheckboxControl, {
					label: t("Scroll motion"), checked: settings.motion, onChange: motion => change({motion}),
					help: t("Readers can pause. Reduced motion is respected.")
				}),
				h(SelectControl, { label: t("Colour"), value: settings.palette, onChange: palette => change({ palette }),
					options: [option(t("Ink & paper"), "paper"), option(t("Pine & mist"), "pine"), option(t("Night edition"), "night")] }),
				h(SelectControl, { label: t("Width"), value: settings.align, onChange: align => change({ align }),
					options: [option(t("Full"), "full"), option(t("Wide"), "wide"), option(t("Theme default"), "")] }),
				plan.title && h(CheckboxControl, {
					label: t("Include headline"), checked: settings.showTitle, onChange: showTitle => change({ showTitle }),
					help: t("Turn off if your theme already displays the post title.")
				}),
				cinematic && h(TextControl, { label:t("Publication"), value: settings.brand, maxLength:32,
					onChange: brand => change({brand, previewId:""}) }),
				cinematic && settings.showTitle && plan.title && h(SelectControl, {
					label: t("Headline emphasis"), value: settings.accent ?? "auto",
					options: [option(t("Automatic"),"auto"),option(t("None"),""),
						...Array.from(new Set(plan.title.match(/[\p{L}\p{M}\p{N}]+/gu) || []), word => option(word,word))],
					onChange: accent => change({accent: accent === "auto" ? undefined : accent, previewId:""})
				}),
				h("h3", null, t("Opening scene")),
				directScene(),
				plan.choices.length > 0 && h("h3", null, t("Editorial choices")),
				plan.choices.map(({ id, heading, why, role }) => {
					const part = plan.parts.find(item => item.id === id);
					if (imageRoles.includes(role)) {
						const type = !cinematic || role === "photograph" ? t("Photograph after") : role === "portrait" ? t("Split scene") : t("Backdrop");
						return h("div", { key: id },
							h("strong", null, type + " · " + sample(part)),
							directScene(part,why)
						);
					}
					const label = role === "focus" ? t("Emphasise") : role === "turn" ? t("Pause before") :
						role === "hold" ? (cinematic ? t("Full screen") : t("Emphasise")) : t("New heading");
					return h(CheckboxControl, {
						key: id, label: label + " · " + (heading || sample(part)), help: why, checked: !settings.omit.includes(id),
						onChange: enabled => change({ omit: enabled ? settings.omit.filter(i => i !== id) : settings.omit.concat(id) })
					});
				}),
				h("h3", null, cinematic ? t("Direct a scene") : t("Section photography")),
				plan.parts.filter(part => (part.level === 2 || part.type === "quote") && !suggested(part.id))
					.map(part => h("details", { key:part.id },
						h("summary", null,(settings.photos[part.id] ? "● " : "") + sample(part)),
						directScene(part)
					)),
				h(SelectControl, { label:t("Another passage"), value:passage, onChange:setPassage,
					options:[option(t("Choose a paragraph…"),""),...plan.parts
						.filter(part => part.type === "paragraph" && !suggested(part.id))
						.map(part => option((settings.photos[part.id] || settings.layouts[part.id] ? "● " : "") + sample(part),part.id))] }),
				passage && directScene(plan.parts.find(p=>p.id === passage)),
				h("p", null, t("Only the Refresh Story block will be replaced. You can undo this in WordPress."))
			)
		));

		return h("div", { className: "rse-composer" },
			h("div", { className: "rse-compose-brand" }, "Refresh / StoryEngine"),
			h("h2", null, t("Shape your article")),
			h("p", null, t("Paste plain text or Markdown. Preview and insert your blocks before leaving this page. The text here is temporary.")),
			previous && h("div", {className:"rse-saved-preview"},
				h("span",null,t("Ready to compare: ") + previewLabel(previous.plan)),
				button(t("Reopen preview"), () => {
					setPlan(previous.plan);
					setSettings(previous.settings);
					setPrevious(null);
					setPassage("");
					setImportError("");
				},"secondary",busy),
				button(t("Forget preview"), invalidate, "tertiary", busy)),
			h(TextControl, { label: t("Headline (optional)"), value: title, onChange:value=>{ invalidate(); setTitle(value); }, disabled: busy,
				placeholder: t("Or start the article with # Headline") }),
			h(TextareaControl, {
				label: t("Article"), rows: 9, value: body, onChange: value => {
					invalidate();
					setBody(value);
					change({ photos: {}, layouts: {}, videos:{cover: settings.videos.cover},
						dissolves:{cover: settings.dissolves.cover}, crops:{cover: settings.crops.cover} });
				},
				placeholder: t("Separate paragraphs with a blank line. Use ## for sections and > for quotes."), disabled: busy
			}),
			edition(),
			cinematic && config.canPlan && config.pictures && h(CheckboxControl, {
				label:t("Let AI select and sequence photography"), checked:pictures, onChange:setPictures, disabled:busy,
				help:t("AI preview sends up to 16 eligible photo thumbnails to OpenAI. Review the selection before inserting.")
			}),
			automatic && (config.stock?.length ? h(SelectControl,{
				label:t("Photography source"), value:source, onChange:setSource, disabled:busy,
				options:["mixed","library","stock"].map(key=>option(sourceLabels[key],key)),
				help:source === "library" ? t("Only eligible Media Library photos. No stock searches.") :
					(source === "stock" ? t("No library search or library thumbnails. ") : t("Includes eligible library thumbnails. ")) +
					sprintf(t("Send short search terms to %s. Review photos before insertion."),config.stock.map(providerLabel).join(", "))
			}) : h("p",{className:"rse-library-only"},
				t("Media Library only. Enable Pexels or Unsplash and allow remote images for stock search. "),
				config.settings && action(t("StoryEngine settings"),config.settings))),
			h("div", { className: "rse-compose-status" },
				stillPicker("cover"),
				h("small", null, sprintf(t("%d words"), words))
			),
			config.canPlan && h(TextControl, { label: t("Optional direction for AI"), value: notes, onChange: setNotes,
				placeholder: t("Who is reading, and what should stay with them?"), disabled: busy }),
			error && h(Notice, { status: "error", isDismissible: false }, error),
			h("div", { className: "rse-compose-actions" },
				config.canPlan && button(t("Preview with AI"), () => request(true), cinematic ? "primary" : "secondary", busy || !words),
				button(t("Preview locally"), () => request(false), config.canPlan && cinematic ? "secondary" : "primary", busy || !words),
				busy && h(Spinner)
			),
			h("small", null, t("Local preview stays on this WordPress site. ") +
				(config.canPlan ? sprintf(t("AI preview sends the text and direction to OpenAI (%s)."), config.model)
					: t("Enable AI planning and add a key in StoryEngine settings for an optional editorial pass."))),
			plan && review()
		);
	}

	function Edit(props) {
		const { attributes, setAttributes } = props;
		const { storyId, theme, motion } = attributes;
		const wrapper = useBlockProps();
		const story = config.stories.find(item => item.value === storyId);
		const picker = h(SelectControl, {
			label: t("Linked story"), value: storyId, options: config.stories,
			onChange: id => setAttributes({ storyId: Number(id) || 0 })
		});
		const choices = values => [option(t("Use story setting"), ""), ...values.map(v => option(v, v))];
		return h("div", wrapper,
			config.canUse && storyId > 0 && h(InspectorControls, null,
				h(PanelBody, { title: t("Linked story") },
					picker,
					story && h("p", null, action(t("Edit story"), story.editUrl), " · ", action(t("Replace media"), story.mediaUrl)),
					h(SelectControl, { label: t("Theme"), value: theme, options: choices(["light", "dark", "mixed"]),
						onChange: value => setAttributes({ theme: value }) }),
					h(SelectControl, { label: t("Motion"), value: motion, options: choices(["none", "low", "medium", "high"]),
						onChange: value => setAttributes({ motion: value }) }),
					h("code", null, '[refresh_story id="' + storyId + '"]')
				)),
			storyId ? h(ServerRender, { block: "refresh/story", attributes })
				: config.canUse ? h(Fragment, null,
					h(Composer, props),
					h("details", { className: "rse-compose-linked" },
						h("summary", null, t("Use a reusable StoryEngine story instead")),
						picker, action(t("Create a story for a shortcode"), config.create)))
					: h("p", null, t("A StoryEngine editor can compose this article."))
		);
	}

	wp.blocks.registerBlockType("refresh/story", {
		apiVersion: config.api,
		title: t("Refresh Story"),
		description: t("Turn an article into editable blocks or link a reusable story."),
		icon: "book-alt", category: "text", keywords: ["article", "storyengine", "magazine"],
		attributes: {
			storyId: { type: "number", default: 0 },
			theme: { type: "string", default: "" },
			motion: { type: "string", default: "" },
			previewMode: { type: "string", default: "desktop" }
		},
		supports: { align: ["wide", "full"], html: false, inserter: !!config.canUse },
		edit: Edit, save: () => null
	});
})(window.wp, window.RefreshStoryEngineBlock);
