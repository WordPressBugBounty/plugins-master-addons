(function(){
//#region dev/js/admin/popup-builder/popup-visitor.js
/**
* Popup Builder: first-time / returning visitor cookie.
*
* Loaded only when a published popup uses the "First Time Visitors" or
* "Returning Visitors" condition. When the WP Consent API is active, the
* cookie waits until the visitor allows the "preferences" category.
*/
(function() {
	"use strict";
	var COOKIE = "jltma_popup_visitor";
	var CATEGORY = "preferences";
	var ONE_YEAR = 31536e3;
	function setCookie() {
		if (document.cookie.indexOf(COOKIE + "=") !== -1) return;
		document.cookie = COOKIE + "=1; max-age=" + ONE_YEAR + "; path=/; SameSite=Lax";
	}
	function init() {
		if (typeof window.wp_has_consent !== "function") {
			setCookie();
			return;
		}
		if (window.wp_has_consent(CATEGORY)) {
			setCookie();
			return;
		}
		document.addEventListener("wp_listen_for_consent_change", function(event) {
			if ((event.detail || {})[CATEGORY] === "allow") setCookie();
		});
	}
	if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
	else init();
})();
//#endregion
})();
