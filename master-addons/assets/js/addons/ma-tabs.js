(function(){
//#region dev/js/addons/free/ma-tabs.js
/**
* Start tabs widget script
*/
(function($, elementor) {
	"use strict";
	var getCurrentLayout = function(layouts) {
		var device = "desktop";
		var devices = [
			"mobile",
			"tablet",
			"desktop"
		];
		try {
			device = window.elementorFrontend.getCurrentDeviceMode();
			devices = window.elementorFrontend.breakpoints.getActiveBreakpointsList({ withDesktop: true });
		} catch (e) {}
		var index = devices.indexOf(device);
		var desktopIndex = devices.indexOf("desktop");
		if (index < 0 || desktopIndex < 0) return layouts.desktop || "tabs";
		var step = index < desktopIndex ? 1 : -1;
		for (var i = index; i >= 0 && i < devices.length; i += step) {
			if (layouts[devices[i]]) return layouts[devices[i]];
			if (i === desktopIndex) break;
		}
		return layouts.desktop || "tabs";
	};
	var JLTMA_Tabs = function($scope, $) {
		try {
			var $tabsWrapper = $scope.find("[data-tabs]"), $tabEffect = $tabsWrapper.data("tab-effect");
			$tabsWrapper.each(function() {
				var tab = $(this);
				var isTabActive = false;
				var isContentActive = false;
				var $navItems = tab.find("[data-tab]");
				var $accordionTitles = tab.find(".jltma--advance-tab-accordion-title");
				var $contents = tab.find(".jltma--advance-tab-content");
				var layouts = tab.data("layouts") || {};
				var hasAccordion = Object.keys(layouts).some(function(device) {
					return layouts[device] === "accordion";
				});
				var eventNs = ".jltmaTabs" + (tab.attr("id") || "");
				$navItems.each(function() {
					if ($(this).hasClass("active")) isTabActive = true;
				});
				$contents.each(function() {
					if ($(this).hasClass("active")) isContentActive = true;
				});
				if (!isContentActive) {
					$contents.eq(0).addClass("active");
					$accordionTitles.eq(0).addClass("active");
					if (!isTabActive) $navItems.eq(0).addClass("active");
				}
				var activateTab = function(tabId) {
					$navItems.removeClass("active").filter(function() {
						return $(this).attr("data-tab-id") === tabId;
					}).addClass("active");
					$accordionTitles.removeClass("active").filter(function() {
						return $(this).attr("data-tab-id") === tabId;
					}).addClass("active");
					$contents.removeClass("active").filter(function() {
						return this.id === tabId;
					}).addClass("active");
				};
				var hasTab = function(tabId) {
					return $contents.filter(function() {
						return this.id === tabId;
					}).length > 0;
				};
				if ($tabEffect == "hover") $navItems.hover(function() {
					activateTab($(this).attr("data-tab-id"));
				});
				else $navItems.click(function() {
					activateTab($(this).attr("data-tab-id"));
				});
				$accordionTitles.on("click", function() {
					var $title = $(this);
					if ($title.hasClass("active")) {
						$title.removeClass("active");
						$contents.filter(function() {
							return this.id === $title.attr("data-tab-id");
						}).removeClass("active");
						return;
					}
					activateTab($title.attr("data-tab-id"));
				}).on("keydown", function(e) {
					if (e.key === "Enter" || e.key === " ") {
						e.preventDefault();
						$(this).trigger("click");
					}
				});
				if (hasAccordion) {
					var applyLayout = function() {
						var isAccordion = getCurrentLayout(layouts) === "accordion";
						tab.toggleClass("jltma--tabs-is-accordion", isAccordion);
						if (!isAccordion && !$contents.filter(".active").length && $contents.length) activateTab($contents.eq(0).attr("id"));
					};
					applyLayout();
					$(window).off("resize" + eventNs).on("resize" + eventNs, applyLayout);
				}
				var openFromHash = function() {
					var tabId = "";
					try {
						tabId = decodeURIComponent(window.location.hash.replace(/^#/, ""));
					} catch (e) {
						return;
					}
					if (!tabId || !hasTab(tabId)) return;
					activateTab(tabId);
					tab[0].scrollIntoView();
				};
				openFromHash();
				$(window).off("hashchange" + eventNs).on("hashchange" + eventNs, openFromHash);
			});
		} catch (e) {}
	};
	$(window).on("elementor/frontend/init", function() {
		elementorFrontend.hooks.addAction("frontend/element_ready/ma-tabs.default", JLTMA_Tabs);
	});
})(jQuery, window.elementorFrontend);
/**
* End tabs widget script
*/
//#endregion
})();
