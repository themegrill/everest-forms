(function ($) {
	"use strict";

	var cfg = window.evfAiIntegration || {};
	var i18n = cfg.i18n || {};
	var apps = cfg.apps || {};
	var current = "claude";
	var generated = null;

	function post(action, data) {
		return $.post(cfg.ajaxUrl, $.extend({ action: action, security: cfg.nonce }, data || {}));
	}

	function message(response) {
		return response && response.data && response.data.message ? response.data.message : i18n.failed;
	}

	function notice(text) {
		$("#evf-ai-result").text(text || "").prop("hidden", !text);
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

		nav.append($("#evf-ai-ready")).insertBefore(settings);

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

	function drawPrompts(app, data) {
		var holder = $("#evf-ai-prompts").empty();

		if (!data) {
			holder.append($('<div class="evf-ai-prompt">').append($("<pre>").attr("data-empty", holder.data("empty"))));
			return;
		}

		app.snippets.forEach(function (item) {
			var box = $('<div class="evf-ai-prompt">');

			if (item.label) {
				box.addClass("evf-ai-prompt--titled").append($('<p class="evf-ai-prompt__label">').text(item.label).append(item.tag ? $('<span class="evf-ai-prompt__tag">').text(item.tag) : ""));
			}

			if (item.hint) {
				box.append($('<p class="evf-ai-prompt__hint">').text(item.hint));
			}

			box.append(
				$('<div class="evf-ai-prompt__code">').append(
					$("<pre>").text(data.snippets[item.key]),
					$('<button type="button" class="evf-ai-iconbtn evf-ai-copy-prompt">').attr({ title: i18n.copy, "aria-label": i18n.copy }).html(cfg.copyIcon)
				)
			);
			holder.append(box);
		});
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
		$("#evf-ai-consent").prop("checked", false);
		$("#evf-ai-create").prop("disabled", true);
		notice("");

		if (generated) {
			showResult(generated);
			return;
		}

		drawPrompts(app, null);
		$("#evf-ai-copy-pass, #evf-ai-once").prop("hidden", true);
		$("#evf-ai-m-user, #evf-ai-m-pass").text("-");
	}

	function showResult(data) {
		generated = data;
		drawPrompts(apps[current], data);
		$("#evf-ai-copy-pass, #evf-ai-once").prop("hidden", false);
		$("#evf-ai-m-user").text(data.login);
		$("#evf-ai-m-pass").text(data.password);
		$("#evf-ai-m-endpoint").text(data.endpoint);
		$("#evf-ai-copy-pass").data("password", data.password.replace(/\s+/g, ""));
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
			$("#evf-ai-consent-text").html(data.consent);
		}
	}

	$(function () {
		if (!$("#evf-ai-connect").length) {
			return;
		}

		initTabs();
		selectApp(current);

		var asks = cfg.asks || [];
		var askIndex = 0;

		$("#evf-ai-ask-next").prop("hidden", asks.length < 2);

		$(document).on("click", ".evf-ai-apps__tab[data-app]", function () {
			selectApp($(this).data("app"));
		});

		$(document).on("change", "#evf-ai-consent", function () {
			$("#evf-ai-create").prop("disabled", !this.checked);
		});

		$(document).on("click", "#evf-ai-manual-toggle", function () {
			var button = $(this);
			var manual = $("#evf-ai-manual").prop("hidden");

			$("#evf-ai-manual").prop("hidden", !manual);
			$("#evf-ai-prompts").prop("hidden", manual);
			button.data("label", button.data("label") || button.text());
			button.text(manual ? button.data("alt") : button.data("label"));
		});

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

			$("#evf-ai-ready-status").removeClass("is-ok is-bad").addClass("is-loading").text(i18n.checking);
			$("#evf-ai-checks").children().addClass("is-loading");

			post("evf_ai_connect_check")
				.done(function (response) {
					if (response.success) {
						applyState(response.data);
					}
				})
				.always(function () {
					$("#evf-ai-checks").children().removeClass("is-loading");
					$("#evf-ai-ready-status").removeClass("is-loading");
					button.prop("disabled", false);
				});
		});

		$(document).on("click", "#evf-ai-create", function () {
			var button = $(this).prop("disabled", true).addClass("evf-ai-busy");

			notice("");

			post("evf_ai_connect_create", { app: apps[current].label })
				.done(function (response) {
					if (response.success) {
						showResult(response.data);
						applyState(response.data);
					} else {
						notice(message(response));
					}
				})
				.fail(function (xhr) {
					notice(message(xhr.responseJSON));
				})
				.always(function () {
					button.removeClass("evf-ai-busy");
					$("#evf-ai-consent").prop("checked", false);
				});
		});

		$(document).on("click", ".evf-ai-remove-one, #evf-ai-revoke", function () {
			var one = $(this).hasClass("evf-ai-remove-one");

			if (!window.confirm(one ? i18n.confirmOne : i18n.confirmAll)) {
				return;
			}

			var link = $(this).prop("disabled", true).addClass("evf-ai-busy");

			post(one ? "evf_ai_connect_remove" : "evf_ai_connect_revoke", one ? { uuid: link.data("uuid") } : {})
				.done(function (response) {
					if (response.success) {
						applyState(response.data);
						generated = null;
						selectApp(current);
						notice(i18n.removed);
					} else {
						notice(message(response));
					}
				})
				.fail(function (xhr) {
					notice(message(xhr.responseJSON));
				})
				.always(function () {
					link.prop("disabled", false).removeClass("evf-ai-busy");
				});
		});

		$(document).on("click", '.evf-ai-fix[data-do="install"], .evf-ai-fix[data-do="activate"]', function () {
			var button = $(this);

			if (!window.confirm("activate" === button.data("do") ? i18n.confirmActivate : i18n.confirmInstall)) {
				return;
			}

			var row = button.closest("li");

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

		$(document).on("click", '.evf-ai-fix[data-do="connect"]', function () {
			setPop(false);
			$(document).trigger("evf-ai-show-connect");

			var target = $("#evf-ai-create").prop("disabled") ? $("#evf-ai-consent") : $("#evf-ai-create");

			target[0].scrollIntoView({ block: "center" });
			target.trigger("focus");
		});
	});
})(jQuery);
