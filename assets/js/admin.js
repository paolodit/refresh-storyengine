(function () {
	"use strict";

	function request(endpoint, payload) {
		var config = window.RefreshStoryEngineAdmin || {};
		var root = config.restRoot || "";

		return fetch(root + endpoint.replace(/^\/+/, ""), {
			method: "POST",
			credentials: "same-origin",
			headers: {
				"Content-Type": "application/json",
				"X-WP-Nonce": config.nonce || ""
			},
			body: JSON.stringify(payload || {})
		}).then(function (response) {
			return response.json().then(function (json) {
				if (!response.ok) {
					throw json;
				}
				return json;
			});
		});
	}

	function collectProviderSetting(button, endpoint) {
		var form = button.closest("form");
		var settings = {};
		var providerKeys = {
			"test-openai": "openai_api_key",
			"test-pexels": "pexels_api_key",
			"test-unsplash": "unsplash_access_key",
			"test-magnific": "magnific_api_key"
		};
		var key = providerKeys[endpoint] || "";

		if (!form || !key) {
			return settings;
		}

		var field = form.querySelector("[name='rse_settings[" + key + "]']");
		if (field) {
			settings[key] = field.value;
		}

		return settings;
	}

	function applySettings(settings, form) {
		if (!settings || !form) {
			return;
		}

		Object.keys(settings).forEach(function (key) {
			var field = form.querySelector("[name='rse_settings[" + key + "]'][type='checkbox']") || form.querySelector("[name='rse_settings[" + key + "]']");
			if (!field) {
				return;
			}

			if (field.type === "checkbox") {
				field.checked = !!parseInt(settings[key], 10);
				return;
			}

			field.value = settings[key];
			if (field.classList.contains("rse-color-field") && window.jQuery && window.jQuery.fn.wpColorPicker) {
				window.jQuery(field).wpColorPicker("color", settings[key]);
			}
			field.dispatchEvent(new Event("change", { bubbles: true }));
		});
	}

	function initSettingsTabs() {
		var tabs = document.querySelectorAll("[data-rse-settings-tab]");
		var panels = document.querySelectorAll("[data-rse-settings-panel]");
		if (!tabs.length || !panels.length) {
			return;
		}

		function activate(name, updateHash) {
			tabs.forEach(function (tab) {
				var active = tab.getAttribute("data-rse-settings-tab") === name;
				tab.classList.toggle("nav-tab-active", active);
				tab.setAttribute("aria-selected", active ? "true" : "false");
			});
			panels.forEach(function (panel) {
				panel.classList.toggle("is-active", panel.getAttribute("data-rse-settings-panel") === name);
			});
			if (updateHash && window.history && window.history.replaceState) {
				window.history.replaceState(null, "", "#" + name);
			}
		}

		tabs.forEach(function (tab) {
			tab.addEventListener("click", function () {
				activate(tab.getAttribute("data-rse-settings-tab"), true);
			});
		});

		var requested = window.location.hash.replace(/^#/, "");
		var valid = Array.prototype.some.call(panels, function (panel) {
			return panel.getAttribute("data-rse-settings-panel") === requested;
		});
		activate(valid ? requested : "connections", false);
	}

	function initColorPickers() {
		if (!window.jQuery || !window.jQuery.fn.wpColorPicker) {
			return;
		}

		window.jQuery(".rse-color-field").wpColorPicker();
	}

	function initRestButtons() {
		document.querySelectorAll(".rse-rest-button").forEach(function (button) {
			button.addEventListener("click", function () {
				var endpoint = button.getAttribute("data-rse-endpoint");
				var target = button.nextElementSibling && button.nextElementSibling.classList.contains("rse-rest-result")
					? button.nextElementSibling
					: button.parentNode && button.parentNode.querySelector(".rse-rest-result");
				var strings = (window.RefreshStoryEngineAdmin && window.RefreshStoryEngineAdmin.strings) || {};

				if (!endpoint) {
					return;
				}

				button.disabled = true;
				if (target) {
					target.className = "rse-rest-result is-loading";
					target.textContent = strings.testing || "Testing...";
				}

				request(endpoint, { settings: collectProviderSetting(button, endpoint) })
					.then(function (json) {
						if (target) {
							target.className = "rse-rest-result is-ok";
							target.textContent = json.message || strings.ok || "Connection OK.";
						}
					})
					.catch(function (error) {
						if (target) {
							target.className = "rse-rest-result is-error";
							target.textContent = (error && error.message) || strings.failed || "Connection failed.";
						}
					})
					.finally(function () {
						button.disabled = false;
					});
			});
		});
	}

	function initThemeScanButtons() {
		document.querySelectorAll(".rse-theme-scan-button").forEach(function (button) {
			button.addEventListener("click", function () {
				var form = button.closest("form");
				var target = button.parentNode && button.parentNode.querySelector(".rse-rest-result");
				var strings = (window.RefreshStoryEngineAdmin && window.RefreshStoryEngineAdmin.strings) || {};

				button.disabled = true;
				if (target) {
					target.className = "rse-rest-result is-loading";
					target.textContent = strings.testing || "Scanning...";
				}

				request("scan-theme", {})
					.then(function (json) {
						applySettings(json.settings || {}, form);
						if (target) {
							target.className = "rse-rest-result is-ok";
							target.textContent = json.message || "Host site scan ready. Review and save.";
						}
					})
					.catch(function (error) {
						if (target) {
							target.className = "rse-rest-result is-error";
							target.textContent = (error && error.message) || strings.failed || "Host site scan failed.";
						}
					})
					.finally(function () {
						button.disabled = false;
					});
			});
		});
	}

	function initAssetActions() {
		document.querySelectorAll(".rse-asset-action").forEach(function (button) {
			button.addEventListener("click", function () {
				var endpoint = button.getAttribute("data-rse-endpoint");
				var storyId = parseInt(button.getAttribute("data-story-id"), 10) || 0;
				var assetId = button.getAttribute("data-asset-id") || "";
				var target = button.parentNode && button.parentNode.querySelector(".rse-rest-result");
				var strings = (window.RefreshStoryEngineAdmin && window.RefreshStoryEngineAdmin.strings) || {};

				if (!endpoint || !storyId || !assetId) {
					return;
				}

				button.disabled = true;
				if (target) {
					target.className = "rse-rest-result is-loading";
					target.textContent = strings.testing || "Working...";
				}

				request(endpoint, { story_id: storyId, asset_id: assetId })
					.then(function (json) {
						if (target) {
							target.className = "rse-rest-result is-ok";
							target.textContent = json.attachment_id ? "Imported." : "Updated.";
						}
						window.setTimeout(function () {
							window.location.reload();
						}, 700);
					})
					.catch(function (error) {
						if (target) {
							target.className = "rse-rest-result is-error";
							target.textContent = (error && error.message) || strings.failed || "Action failed.";
						}
						button.disabled = false;
					});
			});
		});
	}

	function safeMediaUrl(value) {
		try {
			var url = new URL(value, window.location.origin);
			return url.protocol === "https:" || url.origin === window.location.origin ? url.href : "";
		} catch (error) {
			return "";
		}
	}

	function renderMediaResults(card, assets) {
		var container = card.querySelector(".rse-media-results");
		var storyId = parseInt(card.getAttribute("data-story-id"), 10) || 0;
		var assetId = card.getAttribute("data-asset-id") || "";
		var role = card.getAttribute("data-asset-role") || "suggested_media";
		var defaultAlt = card.getAttribute("data-asset-alt") || "";
		var rationale = card.getAttribute("data-asset-rationale") || "";

		if (!container) {
			return;
		}

		container.textContent = "";
		if (!Array.isArray(assets) || !assets.length) {
			var empty = document.createElement("p");
			empty.className = "description";
			empty.textContent = "No matching media found. Refine the search brief and try again.";
			container.appendChild(empty);
			return;
		}

		assets.slice(0, 8).forEach(function (asset) {
			var result = document.createElement("article");
			result.className = "rse-media-result";

			var imageUrl = safeMediaUrl(asset.thumbnail || asset.url || "");
			if (imageUrl) {
				var image = document.createElement("img");
				image.src = imageUrl;
				image.alt = asset.alt || "";
				image.loading = "lazy";
				result.appendChild(image);
			}

			var copy = document.createElement("div");
			var title = document.createElement("strong");
			title.textContent = asset.creator || asset.title || asset.provider || "Media result";
			copy.appendChild(title);

			var credit = document.createElement("span");
			credit.textContent = asset.attribution || asset.provider || "";
			copy.appendChild(credit);

			var choose = document.createElement("button");
			choose.type = "button";
			choose.className = "button button-primary";
			choose.textContent = asset.type === "video" ? "Use this video" : "Use this image";
			choose.addEventListener("click", function () {
				var selected = Object.assign({}, asset, {
					id: assetId,
					status: "approved",
					role: role,
					alt: asset.alt || defaultAlt,
					rationale: rationale
				});
				var selectedAsset = selected;

				choose.disabled = true;
				choose.textContent = asset.provider === "wordpress" || asset.type === "video" ? "Selecting..." : "Selecting and importing...";
				request("approve-asset", { story_id: storyId, asset_id: assetId, asset: selected })
					.then(function (json) {
						selectedAsset = (json && json.asset) || selectedAsset;
						if (asset.provider === "wordpress" || asset.wp_media_id || asset.type === "video") {
							return { asset: selectedAsset };
						}
						return request("import-asset", { story_id: storyId, asset_id: assetId });
					})
					.then(function (json) {
						updateMediaCard({ card: card }, (json && json.asset) || selectedAsset);
						choose.textContent = "Selected";
						var target = card.querySelector(".rse-rest-result");
						if (target) {
							target.className = "rse-rest-result is-ok";
							target.textContent = "Image selected and imported. You can keep reviewing the other slots.";
						}
					})
					.catch(function (error) {
						choose.disabled = false;
						choose.textContent = "Try again";
						var target = card.querySelector(".rse-rest-result");
						if (target) {
							target.className = "rse-rest-result is-error";
							target.textContent = (error && error.message) || "Could not import this image.";
						}
					});
			});

			copy.appendChild(choose);
			result.appendChild(copy);
			container.appendChild(result);
		});
	}

	function mediaCardContext(button) {
		var card = button.closest(".rse-media-review-card");
		return {
			card: card,
			storyId: card ? parseInt(card.getAttribute("data-story-id"), 10) || 0 : 0,
			assetId: card ? card.getAttribute("data-asset-id") || "" : "",
			input: card ? card.querySelector(".rse-media-query") : null,
			promptInput: card ? card.querySelector(".rse-generation-prompt") : null,
			target: card ? card.querySelector(".rse-rest-result") : null
		};
	}

	function showMediaStatus(context, message, state) {
		if (!context.target) {
			return;
		}
		context.target.className = "rse-rest-result " + (state || "is-loading");
		context.target.textContent = message;
	}

	function updateMediaCard(context, asset) {
		if (!context.card || !asset) {
			return;
		}
		var preview = context.card.querySelector(".rse-media-review-card__preview");
		var imageUrl = safeMediaUrl(asset.thumbnail || asset.url || "");
		if (preview && imageUrl) {
			preview.textContent = "";
			var image = document.createElement("img");
			image.src = imageUrl;
			image.alt = asset.alt || "";
			preview.appendChild(image);
		}
		var pill = context.card.querySelector(".rse-status-pill");
		if (pill && asset.status) {
			pill.className = "rse-status-pill rse-status-pill--" + asset.status;
			pill.textContent = asset.status === "rejected" ? "No visual" : "Ready";
		}
		var decided = asset.status === "imported" || asset.status === "approved" || asset.status === "rejected" || (asset.status === "generated" && !!asset.wp_media_id);
		if (decided && context.card.dataset.decided !== "1") {
			context.card.dataset.decided = "1";
			context.card.classList.remove("is-pending");
			context.card.classList.add("is-decided");
			updateMediaProgress();
		}
	}

	function updateMediaProgress() {
		var cards = Array.prototype.slice.call(document.querySelectorAll(".rse-media-review-card"));
		var decided = cards.filter(function (card) { return card.dataset.decided === "1"; }).length;
		var pending = cards.length - decided;
		document.querySelectorAll(".rse-media-progress").forEach(function (progress) {
			progress.classList.toggle("is-complete", pending === 0);
		});
		document.querySelectorAll(".rse-media-progress__title").forEach(function (node) {
			node.textContent = pending === 0 ? "All visuals are decided" : pending + (pending === 1 ? " visual still needs a decision" : " visuals still need decisions");
		});
		document.querySelectorAll(".rse-media-progress__count").forEach(function (node) {
			node.textContent = decided + " of " + cards.length + " complete";
		});
		document.querySelectorAll(".rse-media-progress__footer-message").forEach(function (node) {
			node.textContent = pending === 0 ? "Media review complete. Your story is ready for private preview." : "Finish the remaining decisions, then continue.";
		});
		document.querySelectorAll(".rse-media-continue").forEach(function (link) {
			if (pending === 0) {
				link.textContent = "Continue to preview";
				link.href = link.href.replace(/#.*$/, "#rse-preview");
			}
		});
		var reviewLink = document.querySelector(".rse-media-progress__actions a[href='#rse-first-pending']");
		if (reviewLink && pending === 0) {
			reviewLink.remove();
		}
	}

	function initImageBriefActions() {
		document.querySelectorAll(".rse-improve-image-brief").forEach(function (button) {
			button.addEventListener("click", function () {
				var context = mediaCardContext(button);
				var brief = context.promptInput ? context.promptInput.value.trim() : (context.input ? context.input.value.trim() : "");
				if (!brief) {
					showMediaStatus(context, "Add a visual brief first.", "is-error");
					return;
				}
				button.disabled = true;
				showMediaStatus(context, "Polishing the visual brief...", "is-loading");
				request("generate-image-prompt", { brief: brief })
					.then(function (json) {
						if (context.promptInput) {
							context.promptInput.value = json.prompt || brief;
						}
						showMediaStatus(context, "Brief ready for review.", "is-ok");
					})
					.catch(function (error) {
						showMediaStatus(context, (error && error.message) || "Could not polish the brief.", "is-error");
					})
					.finally(function () { button.disabled = false; });
			});
		});

		document.querySelectorAll(".rse-generate-image").forEach(function (button) {
			button.addEventListener("click", function () {
				var context = mediaCardContext(button);
				var prompt = context.promptInput ? context.promptInput.value.trim() : (context.input ? context.input.value.trim() : "");
				if (!prompt) {
					showMediaStatus(context, "Add a visual brief first.", "is-error");
					return;
				}
				button.disabled = true;
				showMediaStatus(context, "Generating and importing the image...", "is-loading");
				request("generate-story-asset", { story_id: context.storyId, asset_id: context.assetId, prompt: prompt })
					.then(function (json) {
						updateMediaCard(context, json.asset || {});
						showMediaStatus(context, "Generated image is ready.", "is-ok");
						button.textContent = "Generate another";
					})
					.catch(function (error) {
						showMediaStatus(context, (error && error.message) || "Image generation failed.", "is-error");
					})
					.finally(function () { button.disabled = false; });
			});
		});
	}

	function checkEnhancement(context, attempt) {
		showMediaStatus(context, "Magnific is enhancing the image...", "is-loading");
		return request("enhance-asset-status", { story_id: context.storyId, asset_id: context.assetId })
			.then(function (json) {
				if (json.status === "completed") {
					showMediaStatus(context, "Enhanced image imported.", "is-ok");
					window.setTimeout(function () { window.location.reload(); }, 600);
					return;
				}
				if (attempt < 36 && ["failed", "error"].indexOf(json.status) === -1) {
					window.setTimeout(function () { checkEnhancement(context, attempt + 1); }, 5000);
					return;
				}
				showMediaStatus(context, json.status === "failed" ? "Magnific could not enhance this image." : "Enhancement is still running. You can leave this page and check again later.", json.status === "failed" ? "is-error" : "is-ok");
			})
			.catch(function (error) {
				showMediaStatus(context, (error && error.message) || "Could not check the enhancement.", "is-error");
			});
	}

	function initEnhancementActions() {
		document.querySelectorAll(".rse-enhance-image").forEach(function (button) {
			button.addEventListener("click", function () {
				var context = mediaCardContext(button);
				button.disabled = true;
				showMediaStatus(context, "Sending the image to Magnific...", "is-loading");
				request("enhance-asset", { story_id: context.storyId, asset_id: context.assetId, prompt: context.promptInput ? context.promptInput.value.trim() : "" })
					.then(function () { return checkEnhancement(context, 0); })
					.catch(function (error) {
						showMediaStatus(context, (error && error.message) || "Magnific enhancement failed.", "is-error");
						button.disabled = false;
					});
			});
		});

		document.querySelectorAll(".rse-check-enhancement").forEach(function (button) {
			button.addEventListener("click", function () {
				button.disabled = true;
				checkEnhancement(mediaCardContext(button), 36).finally(function () { button.disabled = false; });
			});
		});
	}

	function initMediaSearch() {
		document.querySelectorAll(".rse-media-search").forEach(function (button) {
			button.addEventListener("click", function () {
				var card = button.closest(".rse-media-review-card");
				var endpoint = button.getAttribute("data-rse-endpoint") || "";
				var input = card && card.querySelector(".rse-media-query");
				var query = input ? input.value.trim() : "";
				var type = card ? card.getAttribute("data-asset-type") || "image" : "image";
				var target = card && card.querySelector(".rse-rest-result");

				if (!card || !endpoint || !query) {
					if (target) {
						target.className = "rse-rest-result is-error";
						target.textContent = "Add a search brief first.";
					}
					return;
				}

				button.disabled = true;
				if (target) {
					target.className = "rse-rest-result is-loading";
					target.textContent = "Searching...";
				}

				request(endpoint, { query: query, type: type, limit: 8, orientation: "landscape" })
					.then(function (assets) {
						renderMediaResults(card, assets);
						if (target) {
							target.className = "rse-rest-result is-ok";
							target.textContent = (Array.isArray(assets) ? assets.length : 0) + " options found.";
						}
					})
					.catch(function (error) {
						if (target) {
							target.className = "rse-rest-result is-error";
							target.textContent = (error && error.message) || "Media search failed.";
						}
					})
					.finally(function () {
						button.disabled = false;
					});
			});
		});
	}

	function markJsonEditors() {
		document.querySelectorAll(".rse-json-editor").forEach(function (textarea) {
			function validate() {
				try {
					JSON.parse(textarea.value);
					textarea.classList.remove("rse-json-editor--invalid");
				} catch (error) {
					textarea.classList.add("rse-json-editor--invalid");
				}
			}

			textarea.addEventListener("blur", validate);
		});
	}

	function initStoryDeleteControls() {
		document.querySelectorAll(".rse-delete-story").forEach(function (button) {
			button.addEventListener("click", function (event) {
				var title = button.getAttribute("data-rse-story-title") || "this story";
				if (!window.confirm("Move \"" + title + "\" to Trash? This will stop it rendering anywhere it is mounted, but will not delete the WordPress page.")) {
					event.preventDefault();
				}
			});
		});
	}

	function initModuleEditorPersistence() {
		var storageKey = "rse-module-focus";
		document.querySelectorAll(".rse-module-action").forEach(function (button) {
			button.addEventListener("click", function () {
				var moduleId = button.getAttribute("data-rse-module-focus");
				if (moduleId && window.sessionStorage) {
					window.sessionStorage.setItem(storageKey, moduleId);
				}
			});
		});

		if (!window.sessionStorage) {
			return;
		}

		var focusId = window.sessionStorage.getItem(storageKey);
		if (!focusId) {
			return;
		}
		window.sessionStorage.removeItem(storageKey);
		var module = document.getElementById("rse-module-" + focusId);
		if (!module) {
			return;
		}
		var details = module.querySelector("details");
		if (details) {
			details.open = true;
		}
		module.classList.add("rse-module-review--saved");
		var status = document.createElement("p");
		status.className = "rse-module-review__saved-note";
		status.setAttribute("role", "status");
		status.textContent = "Saved. You are back at this module.";
		module.querySelector(".rse-module-review").prepend(status);
		module.scrollIntoView({ block: "center", behavior: "smooth" });
	}

	function initSourceMapSelection() {
		var inputs = Array.prototype.slice.call(document.querySelectorAll(".rse-module-source-ids"));
		var buttons = Array.prototype.slice.call(document.querySelectorAll(".rse-source-map__add"));
		var feedback = document.querySelector("[data-rse-source-map-feedback]");
		var activeInput = null;

		if (!inputs.length || !buttons.length) {
			return;
		}

		function setActiveInput(input) {
			inputs.forEach(function (candidate) {
				candidate.classList.toggle("is-rse-source-target", candidate === input);
			});
			activeInput = input;
		}

		inputs.forEach(function (input) {
			input.addEventListener("focus", function () {
				setActiveInput(input);
			});
		});

		buttons.forEach(function (button) {
			button.addEventListener("click", function () {
				var id = button.getAttribute("data-rse-source-id") || "";
				if (!activeInput || !id) {
					if (feedback) {
						feedback.textContent = "Select a Linked source blocks field before adding a passage.";
					}
					return;
				}

				var ids = activeInput.value.split(/[\s,]+/).filter(function (value) { return value; });
				if (ids.indexOf(id) === -1) {
					ids.push(id);
					activeInput.value = ids.join(", ");
					activeInput.dispatchEvent(new Event("input", { bubbles: true }));
					activeInput.dispatchEvent(new Event("change", { bubbles: true }));
				}
				if (feedback) {
					feedback.textContent = id + " is linked to the active feature. Save to rebuild it from the new context.";
				}
			});
		});
	}

	function legacyCopyText(text) {
		var textarea = document.createElement("textarea");
		textarea.value = text;
		textarea.setAttribute("readonly", "readonly");
		textarea.style.position = "fixed";
		textarea.style.left = "-9999px";
		document.body.appendChild(textarea);
		textarea.select();
		var copied = document.execCommand("copy");
		textarea.remove();
		return copied;
	}

	function legacyCopyRich(target) {
		var container = document.createElement("div");
		Array.prototype.forEach.call(target.childNodes, function (node) {
			container.appendChild(node.cloneNode(true));
		});
		container.setAttribute("contenteditable", "true");
		container.style.position = "fixed";
		container.style.left = "-9999px";
		container.style.width = "680px";
		document.body.appendChild(container);

		var selection = window.getSelection();
		var range = document.createRange();
		range.selectNodeContents(container);
		selection.removeAllRanges();
		selection.addRange(range);
		var copied = document.execCommand("copy");
		selection.removeAllRanges();
		container.remove();
		return copied;
	}

	function copyLinkedInValue(target, rich) {
		var text = "value" in target ? target.value : target.innerText;
		var html = rich ? target.innerHTML : "";

		if (rich && navigator.clipboard && navigator.clipboard.write && window.ClipboardItem) {
			return navigator.clipboard.write([
				new window.ClipboardItem({
					"text/html": new Blob([html], { type: "text/html" }),
					"text/plain": new Blob([text], { type: "text/plain" })
				})
			]);
		}

		if (!rich && navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text);
		}

		var copied = rich ? legacyCopyRich(target) : legacyCopyText(text);
		return copied ? Promise.resolve() : Promise.reject(new Error("Copy failed"));
	}

	function initLinkedInArticlePack() {
		document.querySelectorAll(".rse-linkedin-copy").forEach(function (button) {
			button.addEventListener("click", function () {
				var targetId = button.getAttribute("data-rse-copy-target") || "";
				var target = targetId ? document.getElementById(targetId) : null;
				var status = button.parentNode && button.parentNode.parentNode
					? button.parentNode.parentNode.querySelector(".rse-linkedin-copy-status")
					: null;
				var original = button.textContent;

				if (!target) {
					return;
				}

				button.disabled = true;
				copyLinkedInValue(target, button.getAttribute("data-rse-copy-format") === "rich")
					.then(function () {
						button.textContent = "Copied";
						if (status) {
							status.textContent = "Copied to clipboard.";
						}
					})
					.catch(function () {
						if (status) {
							status.textContent = "Copy was blocked. Select the field and copy it manually.";
						}
					})
					.finally(function () {
						window.setTimeout(function () {
							button.disabled = false;
							button.textContent = original;
						}, 1400);
					});
			});
		});
	}

	function init() {
		initColorPickers();
		initSettingsTabs();
		markJsonEditors();
		initRestButtons();
		initThemeScanButtons();
		initAssetActions();
		initMediaSearch();
		initImageBriefActions();
		initEnhancementActions();
		initStoryDeleteControls();
		initModuleEditorPersistence();
		initSourceMapSelection();
		initLinkedInArticlePack();
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", init);
	} else {
		init();
	}
})();
