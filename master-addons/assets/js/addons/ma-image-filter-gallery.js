(function(){
//#region dev/js/common/utils.js
/**
* Master Addons - Shared Utilities
*
* Common helper functions used across all widget handlers.
*/
/**
* Get element settings from Elementor
*
* @param {jQuery} $element - The jQuery element
* @param {string} setting - Optional specific setting key
* @returns {*} Settings object or specific setting value
*/
function getElementSettings($element, setting) {
	var elementSettings = {}, modelCID = $element.data("model-cid");
	if (typeof elementorFrontend !== "undefined" && elementorFrontend.isEditMode() && modelCID) {
		var settings = elementorFrontend.config.elements.data[modelCID], type = settings.attributes.widgetType || settings.attributes.elType, settingsKeys = elementorFrontend.config.elements.keys[type];
		if (!settingsKeys) {
			settingsKeys = elementorFrontend.config.elements.keys[type] = [];
			jQuery.each(settings.controls, function(name, control) {
				if (control.frontend_available) settingsKeys.push(name);
			});
		}
		jQuery.each(settings.getActiveControls(), function(controlKey) {
			if (-1 !== settingsKeys.indexOf(controlKey)) elementSettings[controlKey] = settings.attributes[controlKey];
		});
	} else elementSettings = $element.data("settings") || {};
	return getItems(elementSettings, setting);
}
/**
* Get nested items from an object
*
* @param {Object} items - The items object
* @param {string} itemKey - Dot-notation key path
* @returns {*} The value at the key path
*/
function getItems(items, itemKey) {
	if (itemKey) {
		var keyStack = itemKey.split("."), currentKey = keyStack.splice(0, 1);
		if (!keyStack.length) return items[currentKey];
		if (!items[currentKey]) return;
		return getItems(items[currentKey], keyStack.join("."));
	}
	return items;
}
/**
* Get unique loop scope ID
*
* @param {jQuery} $scope - The scope element
* @returns {string} The unique ID
*/
function getUniqueLoopScopeId($scope) {
	if ($scope.data("jltma-template-widget-id")) return $scope.data("jltma-template-widget-id");
	return $scope.data("id");
}
/**
* Observe target element with IntersectionObserver
*
* @param {Element} target - The target element to observe
* @param {Function} callback - Callback when element intersects
* @param {Object} options - IntersectionObserver options
*/
function jltMAObserveTarget(target, callback, options = {}) {
	new IntersectionObserver(function(entries, observer) {
		entries.forEach(function(entry) {
			if (entry.isIntersecting) callback(entry);
		});
	}, options).observe(target);
}
/**
* Strip HTML tags from text
*
* @param {string} text - Text to strip
* @returns {string} Text without HTML tags
*/
function stripTags(text) {
	return text.replace(/<\/?[^>]+(>|$)/g, "");
}
/**
* Check if in Elementor edit mode
*
* @returns {boolean} True if in edit mode
*/
function isEditMode() {
	return typeof elementorFrontend !== "undefined" && elementorFrontend.isEditMode();
}
//#endregion
//#region dev/js/addons/free/ma-image-filter-gallery.js
/**
* Start image filter gallery widget script
*/
(function($, elementor) {
	"use strict";
	var JLTMA_ImageFilterGallery = function($scope, $) {
		var elementSettings = getElementSettings($scope);
		getUniqueLoopScopeId($scope);
		var $galleryWrapper = $scope.find(".jltma-image-filter-gallery");
		if (!$galleryWrapper.length) return;
		var isEditorMode = $galleryWrapper.hasClass("jltma-editor-mode");
		var $filterButtons = $scope.find(".jltma-image-filter-nav li"), $galleryItems = $galleryWrapper.find(".jltma-image-filter-item"), $loadMoreBtn = $scope.find(".jltma-image-filter-load-more-btn"), isMasonry = elementSettings.ma_el_image_gallery_masonry === "yes", isLoadMore = elementSettings.ma_el_image_gallery_load_more === "yes", perLoad = Math.max(1, parseInt(elementSettings.ma_el_image_gallery_load_more_count, 10) || 6), visibleLimit = perLoad, currentFilter = "*", $isotope = null;
		var getVisibleItems = function() {
			var $matching = !currentFilter || currentFilter === "*" ? $galleryItems : $galleryItems.filter(currentFilter);
			if (isLoadMore) {
				$loadMoreBtn.closest(".jltma-image-filter-load-more").toggle($matching.length > visibleLimit);
				return $matching.slice(0, visibleLimit);
			}
			return $matching;
		};
		var applyFilter = function() {
			var $visible = getVisibleItems();
			if (!isLoadMore) {
				if ($isotope) $isotope.isotope({ filter: currentFilter });
				else if (!currentFilter || currentFilter === "*") $galleryItems.show();
				else $galleryItems.hide().filter(currentFilter).show();
				return;
			}
			$galleryItems.removeClass("jltma-ifg-visible");
			$visible.addClass("jltma-ifg-visible");
			if ($isotope) $isotope.isotope({ filter: ".jltma-ifg-visible" });
			else {
				$galleryItems.hide();
				$visible.show();
			}
		};
		if (isLoadMore) {
			$galleryItems.removeClass("jltma-ifg-load-hidden jltma-ifg-visible");
			getVisibleItems().addClass("jltma-ifg-visible");
		}
		if (!isEditorMode) {
			$isotope = $galleryWrapper.isotope({
				itemSelector: ".jltma-image-filter-item",
				layoutMode: isMasonry ? "masonry" : "fitRows",
				percentPosition: true,
				filter: isLoadMore ? ".jltma-ifg-visible" : "*"
			});
			$galleryWrapper.imagesLoaded(function() {
				$isotope.isotope("layout");
			});
		} else if (isLoadMore) applyFilter();
		$filterButtons.off("click.jltmaFilter").on("click.jltmaFilter", function() {
			var $this = $(this);
			$filterButtons.removeClass("active");
			$this.addClass("active");
			currentFilter = $this.attr("data-filter");
			visibleLimit = perLoad;
			applyFilter();
		});
		$loadMoreBtn.off("click.jltmaLoadMore").on("click.jltmaLoadMore", function() {
			visibleLimit += perLoad;
			applyFilter();
		});
		if (elementSettings.ma_el_image_gallery_tooltip === "yes" && typeof tippy === "function") $scope.find(".jltma-image-filter-tooltip").each(function() {
			if (this._tippy) this._tippy.destroy();
			tippy(this, {
				allowHTML: false,
				theme: "jltma-image-filter-tippy-" + $scope.data("id"),
				appendTo: document.body
			});
		});
		if ($.isFunction($.fn.fancybox)) $scope.find("[data-fancybox]").fancybox({});
	};
	$(window).on("elementor/frontend/init", function() {
		elementorFrontend.hooks.addAction("frontend/element_ready/ma-image-filter-gallery.default", JLTMA_ImageFilterGallery);
	});
})(jQuery, window.elementorFrontend);
/**
* End image filter gallery widget script
*/
//#endregion
})();
