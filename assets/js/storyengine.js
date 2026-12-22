(function () {
	"use strict";

	function prefersReducedMotion() {
		return window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
	}

	function initHorizontal(story, rail) {
		if (!rail) {
			return;
		}

		var track = rail.querySelector(".rse-hscroll__track");
		if (!track) {
			return;
		}

		var module = rail.closest(".rse-module");
		var controller = rail._rseHorizontalController;
		if (controller) {
			controller.refresh();
			return;
		}

		controller = { tween: null, distance: 0, scrollStart: 0, scrollRange: 1, raf: 0, refreshRaf: 0 };
		rail._rseHorizontalController = controller;

		var ticking = false;
		var panels = Array.prototype.slice.call(track.querySelectorAll(".rse-hscroll__panel"));

		function clearMode() {
			if (controller.tween) {
				controller.tween.scrollTrigger && controller.tween.scrollTrigger.kill();
				controller.tween.kill();
				controller.tween = null;
			}
			rail.classList.remove("rse-hscroll--native", "rse-hscroll--scrub", "rse-hscroll--stacked");
			if (module) {
				module.classList.remove("rse-module--hscroll-scrub");
				module.style.removeProperty("--rse-hscroll-distance");
				module.style.removeProperty("--rse-hscroll-min-height");
			}
			track.style.removeProperty("transform");
			track.style.removeProperty("display");
			panels.forEach(function (panel) { panel.style.removeProperty("flex-basis"); });
		}

		function stack() {
			clearMode();
			rail.classList.add("rse-hscroll--stacked");
			track.style.display = "grid";
			panels.forEach(function (panel) { panel.style.flexBasis = "auto"; });
			panels.forEach(function (panel) { panel.classList.add("is-item-visible"); });
		}

		function syncPanelFocus(progress) {
			var viewportCenter = window.innerWidth / 2;
			var closest = null;
			var closestDistance = Infinity;
			var progressIndex = Number.isFinite(progress) ? Math.round(progress * Math.max(0, panels.length - 1)) : -1;

			panels.forEach(function (panel) {
				var rect = panel.getBoundingClientRect();
				var panelCenter = rect.left + rect.width / 2;
				var panelDistance = Math.abs(viewportCenter - panelCenter);
				if (progressIndex < 0 && panelDistance < closestDistance) {
					closestDistance = panelDistance;
					closest = panel;
				}
				panel.classList.add("is-item-visible");
				panel.classList.remove("is-item-active");
			});

			if (progressIndex >= 0 && panels[progressIndex]) {
				closest = panels[progressIndex];
			}

			if (closest) {
				closest.classList.add("is-item-active");
			}
		}

		function updateScrub() {
			var progress = clamp((window.scrollY - controller.scrollStart) / controller.scrollRange, 0, 1);
			track.style.transform = "translate3d(" + (-controller.distance * progress).toFixed(2) + "px, 0, 0)";
			rail.style.setProperty("--rse-hscroll-progress", progress.toFixed(4));
			syncPanelFocus(progress);
			ticking = false;
		}

		function requestUpdate() {
			if (ticking) {
				return;
			}

			ticking = true;
			window.requestAnimationFrame(updateScrub);
		}

		function refreshScrub() {
			controller.distance = Math.max(0, track.scrollWidth - rail.clientWidth);
			controller.scrollRange = Math.max(
				controller.distance * 1.28,
				panels.length * Math.min(380, window.innerHeight * 0.42)
			);
			controller.scrollStart = window.scrollY + module.getBoundingClientRect().top + rail.offsetTop - window.innerHeight * 0.14;

			module.style.setProperty("--rse-hscroll-distance", Math.ceil(controller.scrollRange) + "px");
			module.style.setProperty(
				"--rse-hscroll-min-height",
				Math.ceil(rail.offsetTop + rail.offsetHeight + controller.scrollRange + Math.min(180, window.innerHeight * 0.2)) + "px"
			);
			requestUpdate();
		}

		controller.refresh = function () {
			var shouldStack = window.innerWidth < 901 || prefersReducedMotion();
			clearMode();
			if (shouldStack) {
				stack();
				return;
			}
			if (module) {
				refreshScrub();
				if (controller.distance) {
					rail.classList.add("rse-hscroll--scrub");
					module.classList.add("rse-module--hscroll-scrub");
					requestUpdate();
					return;
				}
			}
			rail.classList.add("rse-hscroll--native");
		};

		controller.refresh();
		window.addEventListener("scroll", requestUpdate, { passive: true });
		window.addEventListener("resize", controller.refresh);
		var motionQuery = window.matchMedia ? window.matchMedia("(prefers-reduced-motion: reduce)") : null;
		if (motionQuery) {
			motionQuery.addEventListener ? motionQuery.addEventListener("change", controller.refresh) : motionQuery.addListener(controller.refresh);
		}
		if (window.ResizeObserver) {
			controller.resizeObserver = new ResizeObserver(function () { controller.refresh(); });
			controller.resizeObserver.observe(rail);
			controller.resizeObserver.observe(track);
		}
		if (document.fonts && document.fonts.ready) {
			document.fonts.ready.then(controller.refresh);
		}
	}

	function clamp(value, min, max) {
		return Math.min(max, Math.max(min, value));
	}

	function initStandfirstProgress(story) {
		var blocks = Array.prototype.slice.call(story.querySelectorAll(".rse-module--standfirst .rse-standfirst, .rse-module--closing-reading .rse-source-section .rse-module__heading"));
		if (!blocks.length) {
			return;
		}

		var entries = blocks.map(function (block) {
			var text = block.textContent.trim();
			var letters = [];
			block.setAttribute("aria-label", text);
			block.classList.add("rse-standfirst--progressive");
			block.classList.add("rse-progressive-ink");
			block.textContent = "";

			text.split(/(\s+)/).forEach(function (part) {
				if (/^\s+$/.test(part)) {
					block.appendChild(document.createTextNode(part));
					return;
				}

				var word = document.createElement("span");
				word.className = "rse-standfirst__word rse-progressive-ink__word";
				word.setAttribute("aria-hidden", "true");
				Array.from(part).forEach(function (character) {
					var letter = document.createElement("span");
					letter.className = "rse-standfirst__letter rse-progressive-ink__letter";
					letter.textContent = character;
					word.appendChild(letter);
					letters.push(letter);
				});
				block.appendChild(word);
			});

			return { block: block, module: block.closest(".rse-module"), letters: letters, activeCount: -1 };
		});

		if (prefersReducedMotion()) {
			entries.forEach(function (entry) {
				entry.letters.forEach(function (letter) { letter.classList.add("is-ink"); });
			});
			return;
		}

		var ticking = false;
		function update() {
			entries.forEach(function (entry) {
				var rect = entry.module.getBoundingClientRect();
				var progress = clamp((window.innerHeight * 0.78 - rect.top) / (rect.height + window.innerHeight * 0.24), 0, 1);
				var activeCount = Math.round(progress * entry.letters.length);
				if (activeCount === entry.activeCount) {
					return;
				}
				entry.letters.forEach(function (letter, index) {
					letter.classList.toggle("is-ink", index < activeCount);
				});
				entry.activeCount = activeCount;
			});
			ticking = false;
		}

		function requestUpdate() {
			if (ticking) {
				return;
			}
			ticking = true;
			window.requestAnimationFrame(update);
		}

		update();
		window.addEventListener("scroll", requestUpdate, { passive: true });
		window.addEventListener("resize", requestUpdate);
	}

	function initStepFlows(story) {
		story.querySelectorAll(".rse-sticky__steps").forEach(function (flow) {
			var steps = Array.prototype.slice.call(flow.querySelectorAll(":scope > .rse-step"));
			if (steps.length < 2) {
				return;
			}

			flow.classList.add("rse-sticky__steps--connected");
			var hoveredIndex = -1;
			var scrollProgress = 0;
			var ticking = false;

			function markerCenter() {
				var value = parseFloat(window.getComputedStyle(flow).getPropertyValue("--rse-step-marker-center"));
				return Number.isFinite(value) ? value : 43;
			}

			function setLineBounds() {
				var center = markerCenter();
				var firstCenter = steps[0].offsetTop + center;
				var lastCenter = steps[steps.length - 1].offsetTop + center;
				flow.style.setProperty("--rse-step-line-top", Math.round(firstCenter) + "px");
				flow.style.setProperty("--rse-step-line-bottom", Math.max(0, Math.round(flow.scrollHeight - lastCenter)) + "px");
			}

			function setProgress(progress) {
				var boundedProgress = clamp(progress, 0, 1);
				flow.style.setProperty("--rse-step-progress", boundedProgress.toFixed(4));
				steps.forEach(function (step, stepIndex) {
					step.classList.toggle("is-flow-reached", stepIndex / (steps.length - 1) <= boundedProgress + 0.002);
				});
			}

			function syncProgress() {
				if (hoveredIndex >= 0) {
					setProgress(hoveredIndex / (steps.length - 1));
					return;
				}
				setProgress(scrollProgress);
			}

			function updateScrollProgress() {
				var center = markerCenter();
				var firstCenter = steps[0].getBoundingClientRect().top + center;
				var lastCenter = steps[steps.length - 1].getBoundingClientRect().top + center;
				var revealLine = window.innerHeight * 0.46;
				scrollProgress = clamp((revealLine - firstCenter) / Math.max(1, lastCenter - firstCenter), 0, 1);
				syncProgress();
				ticking = false;
			}

			function requestProgressUpdate() {
				if (ticking) {
					return;
				}
				ticking = true;
				window.requestAnimationFrame(updateScrollProgress);
			}

			steps.forEach(function (step, index) {
				if (!step.hasAttribute("tabindex")) {
					step.tabIndex = 0;
				}
				step.addEventListener("pointerenter", function () { hoveredIndex = index; syncProgress(); });
				step.addEventListener("focusin", function () { hoveredIndex = index; syncProgress(); });
				step.addEventListener("pointerleave", function () { hoveredIndex = -1; syncProgress(); });
				step.addEventListener("focusout", function () { hoveredIndex = -1; syncProgress(); });
			});

			setLineBounds();
			updateScrollProgress();
			window.addEventListener("scroll", requestProgressUpdate, { passive: true });
			window.addEventListener("resize", function () {
				setLineBounds();
				requestProgressUpdate();
			});
			if (window.ResizeObserver) {
				var lineObserver = new ResizeObserver(function () {
					setLineBounds();
					requestProgressUpdate();
				});
				lineObserver.observe(flow);
			}
		});
	}

	function setIndexedChildren(story) {
		story.querySelectorAll(".rse-module").forEach(function (module, index) {
			module.style.setProperty("--rse-module-index", index);
			module.dataset.rseModuleIndex = String(index);

			module.querySelectorAll(".rse-card, .rse-step, .rse-scrollpoint, .rse-hscroll__panel, .rse-evidence__item, .rse-data__point, .rse-diagram__node, .rse-callout__item, .rse-gallery__item, .rse-timeline__item, .rse-comparison article").forEach(function (item, itemIndex) {
				item.style.setProperty("--rse-item-index", itemIndex);
			});
		});
	}

	function initImageStates(story) {
		story.querySelectorAll(".rse-media__image").forEach(function (image) {
			var media = image.closest(".rse-media");

			function markLoaded() {
				if (media) {
					media.classList.add("is-loaded");
				}
			}

			if (image.complete && image.naturalWidth > 0) {
				markLoaded();
			} else {
				image.addEventListener("load", markLoaded, { once: true });
			}
		});
	}

	function initAmbientVideos(story) {
		var videos = Array.prototype.slice.call(story.querySelectorAll(".rse-media__video[autoplay]"));
		if (!videos.length) {
			return;
		}

		function syncPlayback() {
			var reduce = prefersReducedMotion();
			videos.forEach(function (video) {
				if (reduce) {
					video.pause();
					try { video.currentTime = 0; } catch (error) { /* Keep the poster or first frame. */ }
					return;
				}
				var play = video.play();
				if (play && typeof play.catch === "function") {
					play.catch(function () {});
				}
			});
		}

		syncPlayback();
		var motionQuery = window.matchMedia ? window.matchMedia("(prefers-reduced-motion: reduce)") : null;
		if (motionQuery) {
			motionQuery.addEventListener ? motionQuery.addEventListener("change", syncPlayback) : motionQuery.addListener(syncPlayback);
		}
	}

	function initProgress(story) {
		if (story.querySelector(".rse-progress")) {
			return;
		}

		var progress = document.createElement("div");
		progress.className = "rse-progress";
		progress.setAttribute("aria-hidden", "true");
		var bar = document.createElement("span");
		progress.appendChild(bar);
		story.insertBefore(progress, story.firstChild);
		var ticking = false;

		function update() {
			var rect = story.getBoundingClientRect();
			var scrollable = Math.max(1, rect.height - window.innerHeight);
			var progressValue = clamp((0 - rect.top) / scrollable, 0, 1);
			bar.style.transform = "scaleX(" + progressValue.toFixed(4) + ")";
			ticking = false;
		}

		function requestUpdate() {
			if (ticking) {
				return;
			}

			ticking = true;
			window.requestAnimationFrame(update);
		}

		update();
		window.addEventListener("scroll", requestUpdate, { passive: true });
		window.addEventListener("resize", requestUpdate);
	}

	function initSceneContinuity(story) {
		var scenes = Array.prototype.slice.call(story.querySelectorAll(".rse-module[data-rse-scene]"));
		if (!scenes.length) {
			return;
		}

		var ticking = false;

		function updateScenes() {
			var focusLine = window.innerHeight * 0.46;
			var closest = null;
			var closestDistance = Infinity;

			scenes.forEach(function (scene) {
				var rect = scene.getBoundingClientRect();
				var travel = Math.max(1, rect.height + window.innerHeight * 0.35);
				var progress = clamp((window.innerHeight * 0.82 - rect.top) / travel, 0, 1);
				var sceneCenter = rect.top + rect.height / 2;
				var distance = Math.abs(sceneCenter - focusLine);

				scene.style.setProperty("--rse-scene-progress", progress.toFixed(4));
				scene.style.setProperty("--rse-parallax-y", ((progress - 0.5) * 56).toFixed(2) + "px");
				if (progress > 0.08) {
					scene.classList.add("is-scene-entered");
				}
				if (progress > 0.86) {
					scene.classList.add("is-scene-complete");
				} else {
					scene.classList.remove("is-scene-complete");
				}

				if (rect.bottom > 0 && rect.top < window.innerHeight && distance < closestDistance) {
					closest = scene;
					closestDistance = distance;
				}
			});

			scenes.forEach(function (scene) {
				scene.classList.toggle("is-scene-active", scene === closest);
			});
			if (closest) {
				story.style.setProperty("--rse-active-scene", closest.getAttribute("data-rse-scene") || "0");
				story.setAttribute("data-rse-active-role", closest.getAttribute("data-rse-scene-role") || "");
			}
			ticking = false;
		}

		function requestUpdate() {
			if (ticking) {
				return;
			}
			ticking = true;
			window.requestAnimationFrame(updateScenes);
		}

		updateScenes();
		window.addEventListener("scroll", requestUpdate, { passive: true });
		window.addEventListener("resize", requestUpdate);
	}

	function initItemFocus(story) {
		var items = Array.prototype.slice.call(story.querySelectorAll(".rse-step, .rse-scrollpoint, .rse-evidence__item, .rse-data__point, .rse-diagram__node, .rse-callout__item, .rse-gallery__item, .rse-timeline__item, .rse-comparison article"));
		if (!items.length || !("IntersectionObserver" in window)) {
			items.forEach(function (item) {
				item.classList.add("is-item-visible");
			});
			return;
		}

		var ticking = false;

		function visibleRatio(element) {
			var rect = element.getBoundingClientRect();
			var height = Math.max(1, rect.height);
			var visible = Math.min(window.innerHeight, rect.bottom) - Math.max(0, rect.top);
			return clamp(visible / height, 0, 1);
		}

		function isItemActive(item, ratio) {
			var rect = item.getBoundingClientRect();
			var center = rect.top + rect.height / 2;
			var centerDistance = Math.abs(center - window.innerHeight * 0.5) / window.innerHeight;

			if (item.classList.contains("rse-scrollpoint")) {
				return ratio > 0.12 && centerDistance < 0.28;
			}

			if (item.classList.contains("rse-timeline__item")) {
				return ratio > 0.16 && centerDistance < 0.34;
			}

			if (item.classList.contains("rse-hscroll__panel")) {
				return ratio > 0.18 && centerDistance < 0.28;
			}

			return ratio > 0.48;
		}

		function syncItems() {
			items.forEach(function (item) {
				var ratio = visibleRatio(item);
				if (ratio > 0.08) {
					item.classList.add("is-item-visible");
				}

				if (isItemActive(item, ratio)) {
					item.classList.add("is-item-active");
				} else {
					item.classList.remove("is-item-active");
				}
			});
			ticking = false;
		}

		function requestSync() {
			if (ticking) {
				return;
			}

			ticking = true;
			window.requestAnimationFrame(syncItems);
		}

		var observer = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.intersectionRatio > 0.18) {
					entry.target.classList.add("is-item-visible");
				}

				var ratio = visibleRatio(entry.target);
				if (isItemActive(entry.target, ratio)) {
					entry.target.classList.add("is-item-active");
				} else {
					entry.target.classList.remove("is-item-active");
				}
			});
		}, {
			root: null,
			threshold: [0, 0.18, 0.62],
			rootMargin: "0px 0px -10% 0px"
		});

		items.forEach(function (item) {
			observer.observe(item);
		});

		syncItems();
		window.addEventListener("scroll", requestSync, { passive: true });
		window.addEventListener("resize", requestSync);
	}

	function initCountUp(story) {
		var values = Array.prototype.slice.call(story.querySelectorAll(".rse-data__point strong, .rse-evidence__item .rse-item__value"));
		values = values.filter(function (value) {
			return /-?\d/.test(value.textContent || "");
		});

		if (!values.length || prefersReducedMotion()) {
			return;
		}

		function parseValue(text) {
			var cleaned = String(text || "").replace(/,/g, "");
			var match = cleaned.match(/^([^0-9-]*)(-?\d+(?:\.\d+)?)(.*)$/);
			if (!match) {
				return null;
			}

			return {
				prefix: match[1] || "",
				number: parseFloat(match[2]),
				suffix: match[3] || "",
				decimals: match[2].indexOf(".") > -1 ? match[2].split(".")[1].length : 0
			};
		}

		function formatValue(parsed, value) {
			return parsed.prefix + value.toFixed(parsed.decimals) + parsed.suffix;
		}

		function animateValue(element) {
			if (element.dataset.rseCounted === "1") {
				return;
			}

			var original = element.dataset.rseOriginalValue || element.textContent;
			var parsed = parseValue(original);
			if (!parsed) {
				return;
			}

			element.dataset.rseCounted = "1";
			element.dataset.rseOriginalValue = original;

			var start = null;
			var duration = 1100;

			function frame(timestamp) {
				if (start === null) {
					start = timestamp;
				}

				var progress = clamp((timestamp - start) / duration, 0, 1);
				var eased = 1 - Math.pow(1 - progress, 3);
				element.textContent = formatValue(parsed, parsed.number * eased);

				if (progress < 1) {
					window.requestAnimationFrame(frame);
				} else {
					element.textContent = original;
				}
			}

			element.textContent = formatValue(parsed, 0);
			window.requestAnimationFrame(frame);
		}

		if (!("IntersectionObserver" in window)) {
			values.forEach(animateValue);
			return;
		}

		var observer = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					animateValue(entry.target);
					observer.unobserve(entry.target);
				}
			});
		}, {
			rootMargin: "0px 0px -20% 0px",
			threshold: 0.45
		});

		values.forEach(function (value) {
			observer.observe(value);
		});
	}

	function initReveal(story) {
		var modules = Array.prototype.slice.call(story.querySelectorAll(".rse-module"));

		modules.forEach(function (module) {
			module.classList.add("rse-module--ready");
		});

		if (!("IntersectionObserver" in window)) {
			modules.forEach(function (module) {
				module.classList.add("is-visible");
			});
			return;
		}

		var ticking = false;

		function visibleRatio(element) {
			var rect = element.getBoundingClientRect();
			var height = Math.max(1, rect.height);
			var visible = Math.min(window.innerHeight, rect.bottom) - Math.max(0, rect.top);
			return clamp(visible / height, 0, 1);
		}

		function syncModules() {
			var hasVisibleModule = false;
			modules.forEach(function (module) {
				var rect = module.getBoundingClientRect();
				var ratio = visibleRatio(module);

				if (ratio > 0.08 || (rect.top < window.innerHeight * 0.86 && rect.bottom > 0)) {
					module.classList.add("is-visible");
					hasVisibleModule = true;
				}

				if (ratio > 0.34) {
					module.classList.add("is-active");
				} else {
					module.classList.remove("is-active");
				}
			});
			if (hasVisibleModule) {
				story.classList.add("rse-story--scroll-reveal");
			}
			ticking = false;
		}

		function requestSync() {
			if (ticking) {
				return;
			}

			ticking = true;
			window.requestAnimationFrame(syncModules);
		}

		var observer = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.intersectionRatio > 0.12) {
					story.classList.add("rse-story--scroll-reveal");
					entry.target.classList.add("is-visible");
				}

				if (entry.intersectionRatio > 0.45) {
					entry.target.classList.add("is-active");
				} else {
					entry.target.classList.remove("is-active");
				}
			});
		}, {
			root: null,
			threshold: [0, 0.12, 0.45, 0.75],
			rootMargin: "0px 0px -8% 0px"
		});

		modules.forEach(function (module) {
			observer.observe(module);
		});

		syncModules();
		window.addEventListener("scroll", requestSync, { passive: true });
		window.addEventListener("resize", requestSync);
	}

	function initParallax(story) {
		var visuals = Array.prototype.slice.call(story.querySelectorAll(".rse-hero__media .rse-media__image, .rse-overlay__media .rse-media__image, .rse-fullbleed__media .rse-media__image, .rse-callout__media .rse-media__image, .rse-split__media .rse-media__image"));
		if (!visuals.length || window.innerWidth < 901 || prefersReducedMotion()) {
			return;
		}

		var ticking = false;

		function update() {
			var viewportMid = window.innerHeight / 2;
			visuals.forEach(function (image) {
				var rect = image.getBoundingClientRect();
				if (rect.bottom < -80 || rect.top > window.innerHeight + 80) {
					return;
				}

				var center = rect.top + rect.height / 2;
				var distance = clamp((viewportMid - center) / window.innerHeight, -1, 1);
				image.style.setProperty("--rse-parallax", (distance * 24).toFixed(2) + "px");
			});
			ticking = false;
		}

		function requestUpdate() {
			if (ticking) {
				return;
			}

			ticking = true;
			window.requestAnimationFrame(update);
		}

		update();
		window.addEventListener("scroll", requestUpdate, { passive: true });
		window.addEventListener("resize", requestUpdate);
	}

	function initStory(story) {
		if (!story || story.dataset.rseInitialised === "1") {
			return;
		}

		document.body.classList.add("rse-story-mounted");
		var mainContent = story.closest("#main-content, main");
		if (mainContent) {
			mainContent.classList.add("rse-story-host-main");
		}
		function syncViewportWidth() {
			var viewportWidth = document.documentElement.clientWidth || window.innerWidth;
			story.style.setProperty("--rse-viewport-width", viewportWidth + "px");
			story.style.setProperty("--rse-viewport-half", viewportWidth / 2 + "px");
		}
		syncViewportWidth();
		window.addEventListener("resize", syncViewportWidth);
		var host = story.parentElement;
		while (host && host !== document.body) {
			var hostStyle = window.getComputedStyle(host);
			if (/^(hidden|clip)$/.test(hostStyle.overflowX)) {
				host.classList.add("rse-story-host-overflow");
			}
			host = host.parentElement;
		}

		story.dataset.rseInitialised = "1";
		setIndexedChildren(story);
		initImageStates(story);
		initAmbientVideos(story);
		initSceneContinuity(story);
		initStandfirstProgress(story);
		initStepFlows(story);

		var motion = story.getAttribute("data-rse-motion");
		story.querySelectorAll("[data-rse-horizontal-scrolly]").forEach(function (rail) {
			initHorizontal(story, rail);
		});
		if (motion === "none" || prefersReducedMotion()) {
			story.classList.add("rse-story--reduced-motion");
			story.querySelectorAll(".rse-module").forEach(function (module) {
				module.classList.add("is-visible");
			});
			return;
		}

		initProgress(story);
		initReveal(story);
		initItemFocus(story);
		initCountUp(story);
		initParallax(story);

	}

	function init() {
		document.querySelectorAll(".rse-story").forEach(initStory);
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", init);
	} else {
		init();
	}
})();
