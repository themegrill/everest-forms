(function ($) {
	"use strict";

	var cfg = window.evfAiIntegration || {};
	var i18n = cfg.i18n || {};
	var apps = cfg.apps || {};
	var current = "claude";
	var generated = null;
	var bundleUrl = "";
	var manualOpen = false;
	var pane = 0;

	function post(action, data) {
		return $.post(cfg.ajaxUrl, $.extend({ action: action, security: cfg.nonce }, data || {}));
	}

	function message(response) {
		return response && response.data && response.data.message ? response.data.message : i18n.failed;
	}

	function toast(text, type) {
		if (window.evfShowToast) {
			window.evfShowToast(text, type);
		}
	}

	function ask(options, onYes) {
		$.confirm({
			title: options.title || false,
			content: $("<p>").text(options.text).prop("outerHTML"),
			icon: options.danger ? "dashicons dashicons-warning" : "dashicons dashicons-info",
			type: options.danger ? "red" : "blue",
			buttons: {
				confirm: { text: options.ok, btnClass: options.danger ? "btn-red" : "btn-confirm", keys: ["enter"], action: onYes },
				cancel: { text: i18n.cancel }
			}
		});
	}

	function chosenAreas() {
		return $("#" + cfg.areasId).val() || [];
	}

	function changesOn() {
		return $("#" + cfg.changesId).is(":checked");
	}

	function countAbilities() {
		var areas = chosenAreas();
		var on = 0;
		var all = 0;

		$.each(cfg.showcase || {}, function (slug, area) {
			var read = area.read.filter(unlocked).length;
			var write = area.write.filter(unlocked).length;

			all += read + write;

			if (areas.indexOf(slug) > -1) {
				on += read + (changesOn() ? write : 0);
			}
		});

		$("#evf-ai-abilities-open").attr("title", i18n.abilitiesOn.replace("%1$d", on).replace("%2$d", all));
	}

	function unlocked(item) {
		return !item.locked;
	}

	function chip(item) {
		return $('<span class="evf-ai-chip">').toggleClass("is-delete", item["delete"]).text(item.label);
	}

	function actionsLabel(count, open) {
		if (1 === count) {
			return open ? i18n.hideAction : i18n.showAction;
		}

		return (open ? i18n.hideActions : i18n.showActions).replace("%d", count);
	}

	function upgrade(feature) {
		$('<span class="evf-upgradable-feature">').attr("data-feature", feature).appendTo(document.body).trigger("click").remove();
	}

	function areaOption(item) {
		var area = (cfg.showcase || {})[item.id];
		var label;

		if (!area) {
			return item.text;
		}

		label = $('<span class="evf-ai-option__label">').text(area.label);

		if (area.locked) {
			label.prepend($('<span class="dashicons dashicons-lock">')).append($('<span class="evf-ai-pro">').text(i18n.pro));
		}

		return $('<span class="evf-ai-option">').toggleClass("is-locked", !!area.locked).append(
			label,
			$('<span class="evf-ai-option__desc">').text((!changesOn() && area.read_only) || area.description)
		);
	}

	function describeAreas() {
		var select = $("#" + cfg.areasId);

		select.on("select2:opening", function () {
			select.data("select2").options.set("templateResult", areaOption);
		});
	}

	function lockAreas() {
		var select = $("#" + cfg.areasId);
		var locked = cfg.locked || {};

		if ($.isEmptyObject(locked)) {
			return;
		}

		select.val(chosenAreas().filter(function (slug) {
			return !locked[slug];
		})).trigger("change.select2");

		select.on("select2:selecting", function (e) {
			var id = e.params.args.data.id;

			if (locked[id]) {
				e.preventDefault();
				select.selectWoo("close");
				upgrade(locked[id]);
			}
		});
	}

	function showAbilities() {
		var areas = chosenAreas();
		var changes = changesOn();
		var list = $('<div class="evf-ai-list">');
		var shown = [];
		var off = [];
		var locked = [];

		$.each(cfg.showcase || {}, function (slug, area) {
			if (area.locked) {
				locked.push(area.label);
			} else if (areas.indexOf(slug) < 0) {
				off.push(area.label);
			} else {
				shown.push(area);
			}
		});

		list.append(
			$('<div class="evf-ai-list__top">').append(
				$("<span>").append($("<b>").text(i18n.areasOn.replace("%1$d", shown.length).replace("%2$d", shown.length + off.length)), " · " + (changes ? i18n.canMakeChanges : i18n.readOnly)),
				$("<span>").text(i18n.changeWhere)
			)
		);

		if (!changes) {
			list.append($('<div class="evf-ai-list__note">').text(i18n.readOnlyNote));
		}

		shown.forEach(function (area) {
			var write = changes && area.write.length > 0;
			var count = area.read.length + (write ? area.write.length : 0);
			var details = $('<div class="evf-ai-list__details" hidden>');
			var section = $('<div class="evf-ai-list__area">').append(
				$('<div class="evf-ai-list__head">').append($("<h4>").text(area.label), $('<span class="evf-ai-list__can">').toggleClass("is-change", write).text(write ? i18n.canSeeChange : i18n.canSee)),
				$('<div class="evf-ai-list__desc">').text(!write && area.read_only ? area.read_only : area.description)
			);

			if (write && area.note) {
				var risky = area.write.some(function (item) {
					return item["delete"];
				});

				section.append($('<div class="evf-ai-list__safe">').toggleClass("is-delete", risky).append(risky ? cfg.icons.warning : cfg.icons.shield, $("<span>").text(area.note)));
			}

			[["read", i18n.canRead], ["write", i18n.canChange]].forEach(function (kind) {
				if (area[kind[0]].length && ("read" === kind[0] || write)) {
					details.append($('<div class="evf-ai-list__row">').addClass("is-" + kind[0]).append($("<b>").text(kind[1]), $("<div>").append(area[kind[0]].map(chip))));
				}
			});

			section.append($('<button type="button" class="evf-ai-link evf-ai-list__more" aria-expanded="false">').attr({ "data-show": actionsLabel(count, false), "data-hide": actionsLabel(count, true) }).text(actionsLabel(count, false)), details);
			list.append(section);
		});

		if (off.length) {
			list.append($('<div class="evf-ai-list__box">').append($("<b>").text(i18n.offAreas), " " + off.join(", "), $('<div class="evf-ai-list__sub">').text(i18n.offHint)));
		}

		if (locked.length) {
			list.append(
				$('<div class="evf-ai-list__box">').append(
					$("<b>").text(i18n.withPro),
					$('<span class="evf-ai-pro">').text(i18n.pro),
					$('<div class="evf-ai-list__sub">').text(locked.join(", ") + "."),
					$('<button type="button" class="evf-ai-link evf-upgradable-feature">').attr("data-feature", i18n.proFeature).text(i18n.proAdds + " ›")
				)
			);
		}

		$.dialog({
			title: i18n.abilitiesTitle,
			content: list.prop("outerHTML"),
			boxWidth: "min(640px, 94vw)",
			useBootstrap: false,
			backgroundDismiss: true,
			closeIcon: true
		});
	}

	function switchOn() {
		var field = $("#" + cfg.switchId);

		return !field.length || field.is(":checked");
	}

	function copyText(text, button) {
		var $button = $(button);
		var done = function () {
			$button.addClass("is-copied").attr({ title: i18n.copied, "aria-label": i18n.copied });
			setTimeout(function () {
				$button.removeClass("is-copied").attr({ title: i18n.copy, "aria-label": i18n.copy });
			}, 1500);
		};

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, function () {
				fallbackCopy(text);
				done();
			});
			return;
		}

		fallbackCopy(text);
		done();
	}

	function fallbackCopy(text) {
		var area = $("<textarea>").val(text).css({ position: "fixed", opacity: 0 }).appendTo("body");

		area[0].select();
		document.execCommand("copy");
		area.remove();
	}

	function initTabs() {
		var connect = $("#evf-ai-connect");
		var settings = connect.siblings(".everest-forms-card").first();
		var save = connect.closest("form").find("p.submit");
		var nav = $('<div class="evf-ai-tabs" role="tablist">');
		var groups = [settings, connect];
		var active = 0;

		[i18n.tabAbilities, i18n.tabConnect].forEach(function (name, index) {
			$('<button type="button" role="tab" class="evf-ai-tabs__tab">').text(name).attr("data-tab", index).appendTo(nav);
		});

		nav.append($("#evf-ai-abilities-open"), $("#evf-ai-ready")).insertBefore(settings);

		function paint() {
			var on = switchOn();

			groups.forEach(function (group, index) {
				group.prop("hidden", index !== active);
			});
			save.prop("hidden", 0 !== active);
			nav.children(".evf-ai-tabs__tab").each(function (index) {
				var waiting = index > 0 && !on;

				$(this)
					.toggleClass("is-active", index === active)
					.toggleClass("is-disabled", waiting)
					.attr({ "aria-selected": index === active ? "true" : "false", "aria-disabled": waiting ? "true" : "false", title: waiting ? i18n.needsOn : "" });
			});
			(cfg.fieldIds || []).forEach(function (id) {
				$("#" + id).closest(".everest-forms-global-settings").toggle(on);
			});
		}

		function show(index) {
			if (index > 0 && !switchOn()) {
				return;
			}

			active = index;
			paint();

			window.history.replaceState(null, "", "#ai-tab=" + index);
		}

		nav.on("click", ".evf-ai-tabs__tab", function () {
			show(parseInt($(this).attr("data-tab"), 10));
		});

		$(document).on("evf-ai-show-connect", function () {
			show(1);
		});

		$(document).on("change", "#" + cfg.switchId, function () {
			if (!switchOn()) {
				active = 0;
			}

			paint();
		});

		var wanted = /ai-tab=(\d+)/.exec(window.location.hash);

		active = wanted && "1" === wanted[1] && switchOn() ? 1 : 0;
		paint();
	}

	function showPane(index) {
		pane = index;
		$("#evf-ai-out-tabs").children().each(function (i) {
			$(this).toggleClass("is-active", i === index).attr("aria-selected", i === index ? "true" : "false");
		});
		$("#evf-ai-prompts").children().each(function (i) {
			$(this).prop("hidden", i !== index);
		});
		$("#evf-ai-manual").prop("hidden", index !== $("#evf-ai-prompts").children().length);
	}

	function bundleHref() {
		var bin;
		var bytes;
		var i;

		if (!bundleUrl && generated && generated.bundle && window.Blob && window.URL) {
			bin = window.atob(generated.bundle.data);
			bytes = new Uint8Array(bin.length);

			for (i = 0; i < bin.length; i++) {
				bytes[i] = bin.charCodeAt(i);
			}

			bundleUrl = window.URL.createObjectURL(new Blob([bytes], { type: "application/octet-stream" }));
		}

		return bundleUrl;
	}

	function dropBundle() {
		if (bundleUrl) {
			window.URL.revokeObjectURL(bundleUrl);
			bundleUrl = "";
		}
	}

	function quickAction(quick) {
		var href = "bundle" === quick.type ? bundleHref() : (generated.links || {})[quick.link];
		var button;

		if (!href) {
			return "";
		}

		button = $('<a class="everest-forms-btn evf-ai-quick__btn">').attr("href", href).text(quick.label);

		if ("bundle" === quick.type) {
			button.attr("download", generated.bundle.file);
		}

		return $('<div class="evf-ai-quick">').append(button, $('<span class="evf-ai-quick__hint">').text(quick.hint));
	}

	function drawOutput() {
		var app = apps[current];
		var items = generated ? app.snippets : [];
		var tabs = $("#evf-ai-out-tabs").empty();
		var holder = $("#evf-ai-prompts").empty();

		items.concat([{ label: i18n.manual }]).forEach(function (item, index) {
			$('<button type="button" role="tab" class="evf-ai-out__tab">').text(item.label || app.label).attr("data-pane", index).appendTo(tabs);

			if (!item.key) {
				return;
			}

			holder.append(
				$('<div class="evf-ai-prompt">').append(
					item.quick ? quickAction(item.quick) : "",
					item.hint ? $('<p class="evf-ai-prompt__hint">').text(item.hint) : "",
					$('<div class="evf-ai-prompt__code">').append(
						$("<pre>").text(generated.snippets[item.key]),
						$('<button type="button" class="evf-ai-iconbtn evf-ai-copy-prompt">').attr({ title: i18n.copy, "aria-label": i18n.copy }).html(cfg.copyIcon)
					)
				)
			);
		});

		$("#evf-ai-out").prop("hidden", !generated && !manualOpen);
		$("#evf-ai-once").prop("hidden", !generated);
		$("#evf-ai-manual-toggle").attr("aria-expanded", manualOpen ? "true" : "false");
		showPane(manualOpen ? items.length : Math.min(pane, items.length));
	}

	function forget() {
		dropBundle();
		generated = null;
		manualOpen = false;
		pane = 0;
		$("#evf-ai-m-pass").text("-");
		$("#evf-ai-copy-pass").prop("hidden", true).removeData("password");
		drawOutput();
	}

	function selectApp(key) {
		var app = apps[key];

		if (!app) {
			return;
		}

		current = key;
		$(".evf-ai-apps__tab[data-app]").each(function () {
			var on = $(this).data("app") === key;

			$(this).toggleClass("is-active", on).attr("aria-selected", on ? "true" : "false");
		});
		$("#evf-ai-panel-title").text(i18n.title.replace("%s", app.label));
		$("#evf-ai-panel-intro").text(app.intro);
		pane = 0;
		drawOutput();
	}

	function showResult(data) {
		dropBundle();
		generated = data;
		manualOpen = false;
		pane = 0;
		$("#evf-ai-m-user").text(data.login);
		$("#evf-ai-m-pass").text(data.password);
		$("#evf-ai-m-endpoint").text(data.endpoint);
		$("#evf-ai-copy-pass").prop("hidden", false).data("password", data.password.replace(/\s+/g, ""));
		drawOutput();
	}

	function setPop(open) {
		$("#evf-ai-ready-pop").prop("hidden", !open);
		$("#evf-ai-ready-status").attr("aria-expanded", open ? "true" : "false");
	}

	function applyState(data) {
		if (data.checks) {
			$("#evf-ai-checks").html(data.checks);
		}

		if (data.summary) {
			$("#evf-ai-ready-status").removeClass("is-ok is-bad is-loading").addClass(data.summary.ok ? "is-ok" : "is-bad").text(data.summary.text);
		}

		if (undefined !== data.connections) {
			$("#evf-ai-connections").html(data.connections);
		}

		if (data.consent) {
			cfg.consent = data.consent;
		}
	}

	$(function () {
		if (!$("#evf-ai-connect").length) {
			return;
		}

		initTabs();
		selectApp(current);

		var asks = [];
		var askIndex = 0;

		function drawAsks() {
			var areas = chosenAreas();

			asks = (cfg.asks || []).filter(function (ask) {
				return areas.indexOf(ask.area) > -1 && (!ask.write || changesOn());
			}).map(function (ask) {
				return ask.text;
			});
			askIndex = 0;
			$("#evf-ai-ask-text").text(asks[0] || "");
			$(".evf-ai-try").toggle(asks.length > 0);
			$("#evf-ai-ask-next").prop("hidden", asks.length < 2);
		}

		$(document).on("change", "#" + cfg.areasId + ", #" + cfg.changesId, function () {
			countAbilities();
			drawAsks();
		});
		$(document).on("click", "#evf-ai-abilities-open", showAbilities);

		$(document).on("click", ".evf-ai-list__more", function () {
			var button = $(this);
			var open = "true" !== button.attr("aria-expanded");

			button.attr("aria-expanded", open ? "true" : "false").text(button.attr(open ? "data-hide" : "data-show"));
			button.next(".evf-ai-list__details").prop("hidden", !open);
		});
		describeAreas();
		lockAreas();
		countAbilities();
		drawAsks();

		$(document).on("click", ".evf-ai-apps__tab[data-app]", function () {
			selectApp($(this).data("app"));
		});

		$(document).on("click", "#evf-ai-manual-toggle", function () {
			manualOpen = !manualOpen;
			pane = 0;
			drawOutput();
		});

		$(document).on("click", ".evf-ai-out__tab", function () {
			var index = parseInt($(this).attr("data-pane"), 10);

			manualOpen = index === $("#evf-ai-prompts").children().length;
			$("#evf-ai-manual-toggle").attr("aria-expanded", manualOpen ? "true" : "false");
			showPane(index);
		});

		$(document).on("click", "#evf-ai-out-close", forget);

		$(document).on("click", ".evf-ai-copy-prompt", function () {
			copyText($(this).siblings("pre").text(), this);
		});

		$(document).on("click", "#evf-ai-copy-pass", function () {
			copyText($(this).data("password"), this);
		});

		$(document).on("click", "#evf-ai-ask-next", function () {
			var next = askIndex;

			while (asks.length > 1 && next === askIndex) {
				next = Math.floor(Math.random() * asks.length);
			}

			askIndex = next;
			$("#evf-ai-ask-text").text(asks[askIndex]);
		});

		$(document).on("click", "#evf-ai-ask-copy", function () {
			copyText($("#evf-ai-ask-text").text(), this);
		});

		$(document).on("click", "#evf-ai-ready-status", function () {
			setPop($("#evf-ai-ready-pop").prop("hidden"));
		});

		$(document).on("click", function (event) {
			if (!$(event.target).closest("#evf-ai-ready").length) {
				setPop(false);
			}
		});

		$(document).on("keydown", function (event) {
			if ("Escape" === event.key) {
				setPop(false);
			}
		});

		$(document).on("click", "#evf-ai-check", function () {
			var button = $(this).prop("disabled", true);
			var status = $("#evf-ai-ready-status");
			var before = { text: status.text(), className: status.attr("class") };

			function restore(response) {
				status.attr("class", before.className).text(before.text);
				toast(message(response), "error");
			}

			status.removeClass("is-ok is-bad").addClass("is-loading").text(i18n.checking);
			$("#evf-ai-checks").children().addClass("is-loading");

			post("evf_ai_connect_check")
				.done(function (response) {
					if (response && response.success) {
						applyState(response.data);
					} else {
						restore(response);
					}
				})
				.fail(function (xhr) {
					restore(xhr.responseJSON);
				})
				.always(function () {
					$("#evf-ai-checks").children().removeClass("is-loading");
					$("#evf-ai-ready-status").removeClass("is-loading");
					button.prop("disabled", false);
				});
		});

		$(document).on("click", "#evf-ai-create", function () {
			var button = $(this);

			ask({ title: i18n.generateTitle, text: cfg.consent, ok: i18n.generate }, function () {
				button.prop("disabled", true).addClass("evf-ai-busy");

				post("evf_ai_connect_create", { app: apps[current].label })
					.done(function (response) {
						if (response.success) {
							showResult(response.data);
							applyState(response.data);
						} else {
							toast(message(response), "error");
						}
					})
					.fail(function (xhr) {
						toast(message(xhr.responseJSON), "error");
					})
					.always(function () {
						button.prop("disabled", false).removeClass("evf-ai-busy");
					});
			});
		});

		$(document).on("click", ".evf-ai-remove-one, #evf-ai-revoke", function () {
			var link = $(this);
			var one = link.hasClass("evf-ai-remove-one");

			ask({ text: one ? i18n.confirmOne : i18n.confirmAll, ok: one ? i18n.remove : i18n.removeAll, danger: true }, function () {
				link.prop("disabled", true).addClass("evf-ai-busy");

				post(one ? "evf_ai_connect_remove" : "evf_ai_connect_revoke", one ? { uuid: link.data("uuid") } : {})
					.done(function (response) {
						if (response.success) {
							applyState(response.data);
							forget();
							toast(i18n.removed, "success");
						} else {
							toast(message(response), "error");
						}
					})
					.fail(function (xhr) {
						toast(message(xhr.responseJSON), "error");
					})
					.always(function () {
						link.prop("disabled", false).removeClass("evf-ai-busy");
					});
			});
		});

		$(document).on("click", '.evf-ai-fix[data-do="install"], .evf-ai-fix[data-do="activate"]', function () {
			var button = $(this);
			var row = button.closest("li, .evf-ai-need");

			ask({ text: "activate" === button.data("do") ? i18n.confirmActivate : i18n.confirmInstall, ok: i18n["continue"] }, function () {
				button.prop("disabled", true).addClass("evf-ai-busy");
				post("evf_ai_connect_adapter")
					.done(function (response) {
						if (response.success) {
							window.location.reload();
							return;
						}

						row.find("em").text(message(response));
					})
					.fail(function (xhr) {
						row.find("em").text(message(xhr.responseJSON));
					})
					.always(function () {
						button.prop("disabled", false).removeClass("evf-ai-busy");
					});
			});
		});

		$(document).on("click", '.evf-ai-fix[data-do="log"]', function () {
			var button = $(this);
			var row = button.closest("li");

			ask({ text: i18n.confirmLog, ok: i18n["continue"] }, function () {
				button.prop("disabled", true).addClass("evf-ai-busy");
				post("evf_ai_connect_log")
					.done(function (response) {
						if (response.success) {
							applyState(response.data);
							toast(i18n.logOn, "success");
							return;
						}

						row.find("em").text(message(response));
					})
					.fail(function (xhr) {
						row.find("em").text(message(xhr.responseJSON));
					})
					.always(function () {
						button.prop("disabled", false).removeClass("evf-ai-busy");
					});
			});
		});

		$(document).on("click", '.evf-ai-fix[data-do="connect"]', function () {
			setPop(false);
			$(document).trigger("evf-ai-show-connect");

			var target = $("#evf-ai-create, #evf-ai-need").first();

			target[0].scrollIntoView({ block: "center" });
			target.trigger("focus");
		});
	});
})(jQuery);
