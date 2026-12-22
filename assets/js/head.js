/* RM Cookie Consent: runs first in <head>. Reads the stored choice and sets Google Consent Mode defaults. */
(function (w, d) {
	'use strict';
	var c = w.rmConsentConfig || {};
	var CATS = ['preferences', 'statistics', 'marketing'];
	// Tell other floating buttons (e.g. Accessibility Toolkit) which bottom corner the cookie button takes.
	if (c.floatingIcon && /^bottom-(left|right)$/.test(c.position || '')) {
		d.documentElement.classList.add('rm-cc-launcher-' + c.position.slice(7));
	}
	// Site analysis: keep every loaded file in the list it reads (browsers keep 250 by default).
	if (c.scan && w.performance && typeof w.performance.setResourceTimingBufferSize === 'function') {
		w.performance.setResourceTimingBufferSize(5000);
	}

	function read() {
		// Site analysis (administrators only): a fixed state, the stored choice is ignored.
		if (c.scan === 'deny') {
			return null;
		}
		if (c.scan === 'accept') {
			return { v: 1, id: 'scan', rev: c.revision, snap: c.snapshot, ts: Math.floor(Date.now() / 1000), cats: { preferences: 1, statistics: 1, marketing: 1 } };
		}
		var name = (c.cookie || 'rm_consent') + '=';
		var parts = d.cookie ? d.cookie.split('; ') : [];
		for (var i = 0; i < parts.length; i++) {
			if (parts[i].indexOf(name) !== 0) {
				continue;
			}
			try {
				var s = JSON.parse(decodeURIComponent(parts[i].slice(name.length)));
				if (!s || s.v !== 1 || typeof s.id !== 'string' || typeof s.rev !== 'number' || s.rev < c.revision || typeof s.ts !== 'number' || !s.cats || typeof s.cats !== 'object') {
					return null;
				}
				for (var j = 0; j < CATS.length; j++) {
					if (s.cats[CATS[j]] !== 0 && s.cats[CATS[j]] !== 1) {
						return null;
					}
				}
				if (c.days && s.ts + c.days * 86400 < Date.now() / 1000) {
					return null;
				}
				return s;
			} catch (e) {
				return null;
			}
		}
		return null;
	}

	function mode(cats) {
		var g = function (on) { return on ? 'granted' : 'denied'; };
		return {
			functionality_storage: g(cats.preferences),
			personalization_storage: g(cats.preferences),
			analytics_storage: g(cats.statistics),
			ad_storage: g(cats.marketing),
			ad_user_data: g(cats.marketing),
			ad_personalization: g(cats.marketing)
		};
	}

	w.rmConsentRead = read;
	w.rmConsentModeMap = mode;

	if (!c.consentMode) {
		return;
	}
	w.dataLayer = w.dataLayer || [];
	if (typeof w.gtag !== 'function') {
		w.gtag = function () { w.dataLayer.push(arguments); };
	}
	var def = mode({});
	def.security_storage = 'granted';
	def.wait_for_update = 500;
	w.gtag('consent', 'default', def);
	if (c.adsDataRedaction) {
		w.gtag('set', 'ads_data_redaction', true);
	}
	if (c.urlPassthrough) {
		w.gtag('set', 'url_passthrough', true);
	}
	var state = read();
	if (state) {
		w.gtag('consent', 'update', mode(state.cats));
	}
})(window, document);
