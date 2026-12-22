/* Reader enhancement for native Gutenberg editions. All text is in the saved markup. */
(() => {
	"use strict";
	const reduce = matchMedia("(prefers-reduced-motion: reduce)");
	const previewScreen = Number(document.currentScript?.dataset.screen);
	const previewChapter = Number(document.currentScript?.dataset.chapter);
	const clamp = n => Math.min(1, Math.max(0, n));
	const smooth = t => clamp(t) ** 2 * (3 - 2 * clamp(t));
	const icon = {
		pause: '<path d="M8 4v16M16 4v16" stroke-width="3"/>',
		play: '<path d="M6 4v16l14-8Z" fill="currentColor"/>',
		index: '<path d="M4 6h16M4 12h16M4 18h16"/>'
	};

	function control(name, title, action) {
		const button = document.createElement("button");
		button.type = "button";
		button.addEventListener("click", action);
		describe(button, name, title);
		return button;
	}
	function describe(button, name, label) {
		button.setAttribute("aria-label", label);
		button.title = label;
		button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">' + icon[name] + '</svg>';
	}

	function init(root) {
		if (root.hasAttribute("data-cinema")) return;
		root.setAttribute("data-cinema", "");
		const all = selector => Array.from(root.querySelectorAll(selector));
		const opening = root.querySelector(".rse-film-opening");
		const index = root.querySelector(".rse-contents");
		const intro = root.querySelector(".rse-first-words");
		const screens = all(".rse-screen");
		const frames = all(".rse-beat, .rse-film-opening, .rse-emphasis > p, .rse-spoken > figure, .rse-interview-copy > *, .rse-point");
		const staticMode = root.classList.contains("rse-static");
		const controls = document.createElement("div");
		controls.className = "rse-controls";
		let paused = false;
		const active = () => !staticMode && !paused && !reduce.matches;
		const pause = control("pause", "Pause motion", () => {
			paused = !paused;
			refresh();
		});
		const progress = control("index", "Chapters", () => {
			if (!index) return;
			index.open = true;
			index.querySelector("summary")?.focus({preventScroll: true});
			index.scrollIntoView({block:"start"});
		});
		progress.className = "rse-progress";
		if (index) controls.append(progress);
		if (!staticMode) controls.append(pause);
		root.prepend(controls);
		if (intro && opening) {
			const start = document.createElement("button");
			start.type = "button";
			start.className = "rse-start";
			start.textContent = "Begin reading";
			start.addEventListener("click", () => {
				intro.tabIndex = -1;
				intro.focus({preventScroll: true});
				intro.scrollIntoView({block:"center", behavior:active() ? "smooth" : "instant"});
			});
			opening.append(start);
		}
		for (const title of all(".rse-chapter")) {
			const text = title.firstChild;
			if (text?.nodeType !== Node.TEXT_NODE) continue;
			const no = text.data.match(/^\d{1,3}[.]\s+/);
			if (!no) continue;
			const label = document.createElement("span");
			label.className = "rse-no";
			label.textContent = no[0];
			text.deleteData(0, no[0].length);
			title.prepend(label);
		}
		const playing = new Set();
		function videoState(video, show) {
			if (!video || playing.has(video) === show) return;
			if (show) {
				video.muted = true;
				playing.add(video);
				video.play()?.then(() => {
					if (playing.has(video)) video.closest("figure").classList.add("is-playing");
				}).catch(() => { /* The still remains visible if playback is refused. */ });
			} else {
				video.closest("figure").classList.remove("is-playing");
				video.pause();
				playing.delete(video);
			}
		}

		let scheduled = false;
		let previousTop = 0;
		const lifts = new WeakMap();
		function draw() {
			scheduled = false;
			const height = window.innerHeight;
			const bounds = root.getBoundingClientRect();
			// Tuck away controls while reading on a phone. A small scroll back reveals them.
			if (Math.abs(previousTop - bounds.top) > 6 || bounds.top > -height * .2 || bounds.bottom <= height + 1) {
				controls.classList.toggle("is-reading", bounds.top < -height * .2 && bounds.top < previousTop && bounds.bottom > height + 1);
				previousTop = bounds.top;
			}
			progress.style.setProperty("--read", (100 * clamp(-bounds.top / Math.max(bounds.height - height, 1))).toFixed(2) + "%");
			if (!active() || bounds.top > height || bounds.bottom < 0 || document.hidden) {
				for (const video of playing) videoState(video, false);
				return;
			}
			const allowVideo = (root.classList.contains("rse-mobile-video") || bounds.width > 760) && !navigator.connection?.saveData;
			// Batch reads before writes. Measure stable boxes; the text itself is never pinned.
			const areas = screens.map(s => s.parentElement.getBoundingClientRect());
			const beats = frames.map(frame => frame.getBoundingClientRect());
			screens.forEach((screen, i) => {
				const { top, bottom, height: travel } = areas[i];
				const visible = bottom > 0 && top < height;
				videoState(screen.querySelector("video"), visible && allowVideo);
				if (!visible) return;
				const t = clamp((height - top) / (height + travel));
				screen.style.setProperty("--push", (1 + .105 * t).toFixed(4));
				screen.style.setProperty("--dissolve", smooth((t - .41) / .19).toFixed(4));
				const exposure = Math.min((height - top) / height, bottom / height);
				screen.style.setProperty("--exposure", (.18 + .82 * smooth(exposure / .75)).toFixed(4));
			});
			frames.forEach((frame,i) => {
				const rect = beats[i];
				const top = rect.top - (lifts.get(frame) || 0);
				const bottom = top + rect.height;
				if (bottom < -100 || top > height + 100) return;
				const openingFrame = frame === opening;
				const full = openingFrame || frame.classList.contains("rse-beat");
				const allowance = full ? Math.min(.23 * height, rect.height / 3) : 0;
				const entering = (height - top - allowance) / (height * (full ? .34 : .19));
				const leaving = (bottom - allowance) / (height * (full ? .34 : .15));
				const presence = smooth(Math.min(entering, leaving));
				frame.style.setProperty("--presence", (.08 + .92 * presence).toFixed(3));
				const lift = Math.round(180 * (1 - smooth(entering))) / 10;
				lifts.set(frame,lift);
				frame.style.setProperty("--lift", lift + "px");
				if (openingFrame) frame.style.setProperty("--hint", clamp(1 + 5 * top / height));
			});
		}
		function queue() {
			if (!scheduled) {
				scheduled = true;
				requestAnimationFrame(draw);
			}
		}

		function refresh() {
			root.classList.toggle("rse-playing", active());
			pause.hidden = staticMode || reduce.matches;
			describe(pause, paused ? "play" : "pause", paused ? "Resume motion" : "Pause motion");
			queue();
		}
		window.addEventListener("scroll", queue, { passive:true });
		window.addEventListener("resize", queue);
		document.addEventListener("visibilitychange", queue);
		root.addEventListener("toggle", queue, true);
		reduce.addEventListener?.("change",refresh);
		if ("ResizeObserver" in window) new ResizeObserver(queue).observe(root);
		refresh();
	}
	function start() {
		document.querySelectorAll(".rse-edition.rse-film").forEach(init);
		if (previewChapter > 0 || previewScreen >= 0) {
			window.addEventListener("load", () => {
				if (previewChapter > 0) {
					// Chapter headings only: the contents list repeats the same words.
					const chapter = document.querySelectorAll(".rse-edition h2.rse-chapter")[previewChapter-1];
					(chapter?.closest(".rse-shot, .rse-interview") || chapter)?.scrollIntoView();
					return;
				}
				const target = document.querySelectorAll(".rse-film > .rse-shot:not(.rse-prologue), .rse-film > .rse-interview, .rse-film > .rse-plate");
				const scenes = Array.from(target).filter(el=>el.classList.contains("rse-plate") || el.querySelector(".rse-screen"));
				scenes[previewScreen]?.scrollIntoView();
			}, { once:true });
		}
	}
	if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
	else start();
})();
