(function(){
//#region dev/js/addons/free/ma-progressbar.js
/**
* Start progressbar widget script
*/
(function($, elementor) {
	"use strict";
	/**
	* Animated progress bar helper
	*
	* @param {string} id - Progress bar ID
	* @param {string} type - Progress bar type (line, line-bubble, circle, fan)
	* @param {number} value - Progress value
	* @param {string} strokeColor - Stroke color
	* @param {string} trailColor - Trail color
	* @param {number} strokeWidth - Stroke width
	* @param {number} strokeTrailWidth - Trail stroke width
	*/
	/**
	* Put the "line-bubble" label right above the bar.
	*
	* The bubble CSS places it at 56% of the wrapper height, which only fitted
	* the old fixed 50px wrapper. Now the wrapper fits its content, so compute
	* the top from the bar position. The Bubble Position control still wins,
	* because its CSS uses !important.
	*
	* @param {jQuery} $wrapper - Progress bar wrapper
	* @param {SVGElement} svg - Progress bar SVG
	*/
	function placeBubble($wrapper, svg) {
		var $label = $wrapper.find(".ldBar-label"), gap = 5, labelHeight, marginTop, space;
		if (!$label.length) return;
		function barTop() {
			return svg.getBoundingClientRect().top - $wrapper.get(0).getBoundingClientRect().top;
		}
		labelHeight = $label.outerHeight();
		marginTop = parseFloat($label.css("margin-top")) || 0;
		space = labelHeight + gap - barTop();
		if (space > 0) $wrapper.css("padding-top", (parseFloat($wrapper.css("padding-top")) || 0) + space + "px");
		$label.css("top", barTop() - labelHeight - gap - marginTop + "px");
	}
	/**
	* Crop the preset SVG to the drawn stroke.
	*
	* ldBar pads the SVG viewBox by 1.5x the stroke width on every side, so each
	* preset showed empty space around the bar. Crop the viewBox to the stroke
	* (half the stroke width around the path) and keep the bar size as before.
	*
	* Line presets: the wrapper has a fixed 50px height and the SVG stretches to
	* it, so set the SVG height to the bar thickness (2px per stroke unit) and
	* let the wrapper fit its content.
	* Circle and Fan: only crop top and bottom; the SVG height then follows the
	* new viewBox ratio and the ring keeps its size.
	*
	* @param {string} triggerClass - Progress bar wrapper selector
	* @param {string} type - Progress bar type (line, line-bubble, circle, fan)
	* @param {number} strokeWidth - Stroke width
	* @param {number} strokeTrailWidth - Trail stroke width
	*/
	function fitSvgToStroke(triggerClass, type, strokeWidth, strokeTrailWidth) {
		var $wrapper = $(triggerClass), svg = $wrapper.find("svg").get(0), thickness = Math.max(parseFloat(strokeWidth) || 0, parseFloat(strokeTrailWidth) || 0) || 1, half = thickness / 2, viewBox, box;
		if (!svg) return;
		if ("line" == type || "line-bubble" == type) {
			$(svg).attr("viewBox", "0 " + (10 - half) + " 100 " + thickness).css({
				display: "block",
				height: thickness * 2 + "px"
			});
			$wrapper.css("height", "auto");
			if ("line-bubble" == type) placeBubble($wrapper, svg);
			return;
		}
		viewBox = (svg.getAttribute("viewBox") || "").split(/[\s,]+/).map(parseFloat);
		try {
			box = svg.querySelector("path").getBBox();
		} catch (e) {
			box = null;
		}
		if (viewBox.length !== 4 || !box || !box.height) return;
		$(svg).attr("viewBox", [
			viewBox[0],
			box.y - half,
			viewBox[2],
			box.height + thickness
		].join(" ")).css("display", "block");
	}
	function animatedProgressbar(id, type, value, strokeColor, trailColor, strokeWidth, strokeTrailWidth) {
		var triggerClass = ".jltma-progress-bar-" + id;
		if ("line" == type) new ldBar(triggerClass, {
			"type": "stroke",
			"path": "M0 10L100 10",
			"aspect-ratio": "none",
			"stroke": strokeColor,
			"stroke-trail": trailColor,
			"stroke-width": strokeWidth,
			"stroke-trail-width": strokeTrailWidth
		}).set(value);
		if ("line-bubble" == type) {
			new ldBar(triggerClass, {
				"type": "stroke",
				"path": "M0 10L100 10",
				"aspect-ratio": "none",
				"stroke": strokeColor,
				"stroke-trail": trailColor,
				"stroke-width": strokeWidth,
				"stroke-trail-width": strokeTrailWidth
			}).set(value);
			jQuery(jQuery(".jltma-progress-bar-" + id).find(".ldBar-label")).animate({ left: value + "%" }, 1e3, "swing");
		}
		if ("circle" == type) new ldBar(triggerClass, {
			"type": "stroke",
			"path": "M50 10A40 40 0 0 1 50 90A40 40 0 0 1 50 10",
			"stroke-dir": "normal",
			"stroke": strokeColor,
			"stroke-trail": trailColor,
			"stroke-width": strokeWidth,
			"stroke-trail-width": strokeTrailWidth
		}).set(value);
		if ("fan" == type) new ldBar(triggerClass, {
			"type": "stroke",
			"path": "M10 90A40 40 0 0 1 90 90",
			"stroke": strokeColor,
			"stroke-trail": trailColor,
			"stroke-width": strokeWidth,
			"stroke-trail-width": strokeTrailWidth
		}).set(value);
		fitSvgToStroke(triggerClass, type, strokeWidth, strokeTrailWidth);
	}
	var JLTMA_ProgressBar = function($scope, $) {
		var id = $scope.data("id"), $progressBarWrapper = $scope.find(".jltma-progress-bar-" + id), type = $progressBarWrapper.data("type"), value = $progressBarWrapper.data("progress-bar-value"), strokeWidth = $progressBarWrapper.data("progress-bar-stroke-width"), strokeTrailWidth = $progressBarWrapper.data("progress-bar-stroke-trail-width"), color = $progressBarWrapper.data("stroke-color"), trailColor = $progressBarWrapper.data("stroke-trail-color");
		$progressBarWrapper.find("svg").remove();
		$progressBarWrapper.find(".ldBar-label").remove();
		$progressBarWrapper.removeClass("ldBar");
		animatedProgressbar(id, type, value, color, trailColor, strokeWidth, strokeTrailWidth);
	};
	$(window).on("elementor/frontend/init", function() {
		elementorFrontend.hooks.addAction("frontend/element_ready/ma-progressbar.default", JLTMA_ProgressBar);
	});
})(jQuery, window.elementorFrontend);
/**
* End progressbar widget script
*/
//#endregion
})();
