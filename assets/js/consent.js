/*!
 * RM Cookie Consent runtime: banner, preferences, script activation, placeholders.
 * No dependencies. Reads window.rmConsentConfig and helpers defined by head.js.
 */
(function (w, d) {
	'use strict';

	var c = w.rmConsentConfig;
	if (!c || w.rmConsent) {
		return;
	}

	var OPT = ['preferences', 'statistics', 'marketing'];
	var root = d.getElementById('rm-cc');
	var state = typeof w.rmConsentRead === 'function' ? w.rmConsentRead() : null;
	var listeners = [];
	var opener = null;
	var gpc = !!c.gpc && w.navigator.globalPrivacyControl === true;
	var queue = [];
	var running = false;
	var FOCUSABLE = 'button:not([disabled]):not([hidden]), a[href], input:not([disabled]), [tabindex]:not([tabindex="-1"])';

	w.wp_consent_type = 'optin';

	function view(name) {
		return root ? root.querySelector('[data-rm-view="' + name + '"]') : null;
	}

	function show(name, on) {
		var el = view(name);
		if (el) {
			el.hidden = !on;
		}
	}

	function has(cat) {
		return cat === 'necessary' || (!!state && state.cats[cat] === 1);
	}

	function uuid() {
		if (w.crypto && typeof w.crypto.randomUUID === 'function') {
			return w.crypto.randomUUID();
		}
		var b = new Uint8Array(16);
		w.crypto.getRandomValues(b);
		b[6] = (b[6] & 15) | 64;
		b[8] = (b[8] & 63) | 128;
		var h = [];
		for (var i = 0; i < 16; i++) {
			h.push((b[i] + 256).toString(16).slice(1));
		}
		h = h.join('');
		return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
	}

	function bools(cats) {
		var out = {};
		OPT.forEach(function (k) {
			out[k] = cats[k] === 1;
		});
		return out;
	}

	function serviceName(key) {
		var list = c.services || [];
		for (var i = 0; i < list.length; i++) {
			if (list[i].key === key) {
				return list[i].name;
			}
		}
		return key || '';
	}

	/* ---------- storage and side effects ---------- */

	function writeCookie(s) {
		var v = c.cookie + '=' + encodeURIComponent(JSON.stringify(s)) + '; path=/; max-age=' + c.days * 86400 + '; SameSite=Lax';
		if (w.location.protocol === 'https:') {
			v += '; Secure';
		}
		d.cookie = v;
	}

	function log(method) {
		if (!c.logUrl || typeof w.fetch !== 'function') {
			return;
		}
		try {
			w.fetch(c.logUrl, {
				method: 'POST',
				keepalive: true,
				credentials: 'omit',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					consent_id: state.id,
					categories: bools(state.cats),
					revision: state.rev,
					snapshot: state.snap,
					method: method,
					url: String(w.location.href).split('#')[0].slice(0, 2000)
				})
			}).catch(function () {});
		} catch (e) {
			/* logging never breaks the page */
		}
	}

	function deleteCookies(cats) {
		var patterns = [];
		cats.forEach(function (cat) {
			patterns = patterns.concat((c.cookiesByCategory || {})[cat] || []);
		});
		if (!patterns.length) {
			return;
		}
		var host = w.location.hostname.split('.');
		var domains = [''];
		for (var i = 0; i < host.length - 1; i++) {
			var dom = host.slice(i).join('.');
			domains.push('; domain=' + dom, '; domain=.' + dom);
		}
		d.cookie.split('; ').forEach(function (pair) {
			var name = pair.split('=')[0];
			var hit = patterns.some(function (p) {
				return p.charAt(p.length - 1) === '*' ? name.indexOf(p.slice(0, -1)) === 0 : name === p;
			});
			if (!hit || name === c.cookie) {
				return;
			}
			domains.forEach(function (dom) {
				d.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + dom;
			});
		});
	}

	function tellWpConsent() {
		if (typeof w.wp_set_consent !== 'function') {
			return;
		}
		var val = function (on) { return on ? 'allow' : 'deny'; };
		w.wp_set_consent('functional', 'allow');
		w.wp_set_consent('preferences', val(has('preferences')));
		w.wp_set_consent('statistics', val(has('statistics')));
		w.wp_set_consent('statistics-anonymous', val(has('statistics')));
		w.wp_set_consent('marketing', val(has('marketing')));
	}

	function applyConsent() {
		if (c.consentMode && typeof w.gtag === 'function' && typeof w.rmConsentModeMap === 'function') {
			w.gtag('consent', 'update', w.rmConsentModeMap(state.cats));
		}
		tellWpConsent();
		activateStyles();
		activateScripts();
		updatePlaceholders();
	}

	/* ---------- choices ---------- */

	function choose(cats, method) {
		var prev = state;
		var clean = {};
		OPT.forEach(function (k) {
			clean[k] = cats[k] ? 1 : 0;
		});
		state = {
			v: 1,
			id: prev ? prev.id : uuid(),
			rev: c.revision,
			snap: c.snapshot,
			cats: clean,
			ts: Math.floor(Date.now() / 1000)
		};
		writeCookie(state);
		log(method);
		closeAll();
		renderId();
		var revoked = prev ? OPT.filter(function (k) { return prev.cats[k] === 1 && clean[k] === 0; }) : [];
		var detail = { categories: { necessary: true, preferences: !!clean.preferences, statistics: !!clean.statistics, marketing: !!clean.marketing }, method: method, first: !prev };
		if (revoked.length) {
			emit(detail);
			deleteCookies(revoked);
			w.location.reload();
			return;
		}
		applyConsent();
		emit(detail);
	}

	function emit(detail) {
		var ev;
		try {
			ev = new w.CustomEvent('rm:consent', { detail: detail });
		} catch (e) {
			ev = d.createEvent('CustomEvent');
			ev.initCustomEvent('rm:consent', false, false, detail);
		}
		d.dispatchEvent(ev);
		listeners.slice().forEach(function (cb) {
			try {
				cb(detail);
			} catch (e) {
				/* a listener error must not stop the others */
			}
		});
	}

	function all(on) {
		return { preferences: on, statistics: on, marketing: on && !gpc };
	}

	/* ---------- script activation ---------- */

	function activateScripts() {
		var nodes = d.querySelectorAll('script[type="text/plain"][data-rm-category]');
		for (var i = 0; i < nodes.length; i++) {
			var el = nodes[i];
			if (!el.rmQueued && has(el.getAttribute('data-rm-category'))) {
				el.rmQueued = true;
				queue.push(el);
			}
		}
		if (!running) {
			next();
		}
	}

	/* Stylesheets and style blocks (e.g. Google Fonts): no order to keep, they load at once. */
	function activateStyles() {
		var links = d.querySelectorAll('link[data-rm-href][data-rm-category]');
		for (var i = 0; i < links.length; i++) {
			if (has(links[i].getAttribute('data-rm-category'))) {
				links[i].setAttribute('href', links[i].getAttribute('data-rm-href'));
				links[i].removeAttribute('data-rm-href');
				links[i].removeAttribute('data-rm-category');
				links[i].removeAttribute('data-rm-service');
			}
		}
		var styles = d.querySelectorAll('style[type="text/plain"][data-rm-category]');
		for (var j = 0; j < styles.length; j++) {
			var el = styles[j];
			if (!has(el.getAttribute('data-rm-category'))) {
				continue;
			}
			var s = d.createElement('style');
			for (var k = 0; k < el.attributes.length; k++) {
				var a = el.attributes[k];
				if (a.name !== 'type' && a.name.indexOf('data-rm-') !== 0) {
					s.setAttribute(a.name, a.value);
				}
			}
			if (el.nonce) {
				s.nonce = el.nonce;
			}
			s.textContent = el.textContent;
			el.parentNode.replaceChild(s, el);
		}
	}

	function next() {
		var el = queue.shift();
		if (!el) {
			running = false;
			return;
		}
		running = true;
		if (!el.parentNode) {
			next();
			return;
		}
		var s = d.createElement('script');
		for (var i = 0; i < el.attributes.length; i++) {
			var a = el.attributes[i];
			if (a.name !== 'type' && a.name !== 'src' && a.name.indexOf('data-rm-') !== 0) {
				s.setAttribute(a.name, a.value);
			}
		}
		if (el.nonce) {
			s.nonce = el.nonce;
		}
		var type = el.getAttribute('data-rm-type');
		if (type) {
			s.setAttribute('type', type);
		}
		var src = el.getAttribute('data-rm-src');
		s.async = el.hasAttribute('async');
		var wait = !!src && !s.async;
		if (src) {
			s.setAttribute('src', src);
		} else {
			s.text = el.textContent;
		}
		if (wait) {
			var done = function () {
				s.onload = s.onerror = null;
				next();
			};
			s.onload = done;
			s.onerror = done;
			el.parentNode.replaceChild(s, el);
			return;
		}
		el.parentNode.replaceChild(s, el);
		next();
	}

	/* ---------- iframe placeholders ---------- */

	function updatePlaceholders() {
		// Elementor lightbox videos: the overlay that opens the video waits for consent too.
		var boxes = d.querySelectorAll('[data-rm-lightbox]');
		for (var j = 0; j < boxes.length; j++) {
			var o = boxes[j];
			var lcat = o.getAttribute('data-rm-lightbox');
			var lph = o.previousElementSibling && o.previousElementSibling.className === 'rm-cc-placeholder' ? o.previousElementSibling : null;
			if (has(lcat)) {
				o.style.display = '';
				if (lph) {
					lph.parentNode.removeChild(lph);
				}
			} else if (!lph) {
				o.parentNode.insertBefore(placeholder(o, lcat), o);
				o.style.display = 'none';
			}
		}
		var frames = d.querySelectorAll('iframe[data-rm-src][data-rm-category]');
		for (var i = 0; i < frames.length; i++) {
			var f = frames[i];
			var cat = f.getAttribute('data-rm-category');
			var ph = f.previousElementSibling && f.previousElementSibling.className === 'rm-cc-placeholder' ? f.previousElementSibling : null;
			if (has(cat)) {
				f.setAttribute('src', f.getAttribute('data-rm-src'));
				f.removeAttribute('data-rm-src');
				f.hidden = false;
				if (ph) {
					ph.parentNode.removeChild(ph);
				}
			} else if (!ph) {
				f.parentNode.insertBefore(placeholder(f, cat), f);
				f.hidden = true;
			}
		}
	}

	function placeholder(f, cat) {
		var box = d.createElement('div');
		box.className = 'rm-cc-placeholder';
		box.setAttribute('data-rm-ignore', '');
		var wd = f.getAttribute('width');
		var ht = f.getAttribute('height');
		if (wd && /^\d+$/.test(wd)) {
			box.style.maxWidth = wd + 'px';
		}
		if (wd && ht && /^\d+$/.test(wd) && /^\d+$/.test(ht)) {
			box.style.aspectRatio = wd + ' / ' + ht;
		}
		var p = d.createElement('p');
		p.textContent = String((c.texts || {}).placeholder || '%s').replace('%s', serviceName(f.getAttribute('data-rm-service')));
		var b = d.createElement('button');
		b.type = 'button';
		b.className = 'rm-cc-btn rm-cc-btn--primary';
		b.setAttribute('data-rm-load', cat);
		b.textContent = (c.texts || {}).placeholderButton || 'OK';
		box.appendChild(p);
		box.appendChild(b);
		return box;
	}

	/* ---------- banner and preferences ---------- */

	/**
	 * Space the open banner takes at the bottom of the viewport, for other fixed widgets
	 * (e.g. the Accessibility Toolkit button): --rm-cc-banner-h on <html>, plus
	 * rm-cc-at-left / rm-cc-at-right for the bottom corners it covers.
	 */
	var spaceObserver = null;
	function bannerSpace() {
		var h = d.documentElement;
		var el = root && !root.hidden ? root.querySelector('[data-rm-view="banner"]:not([hidden]), [data-rm-view="info"]:not([hidden])') : null;
		h.classList.remove('rm-cc-at-left', 'rm-cc-at-right');
		if (!el) {
			h.style.removeProperty('--rm-cc-banner-h');
			return;
		}
		var r = el.getBoundingClientRect();
		var vh = w.innerHeight || d.documentElement.clientHeight;
		var vw = w.innerWidth || d.documentElement.clientWidth;
		var space = r.height && vh - r.bottom <= 96 ? Math.max(0, Math.round(vh - r.top)) : 0;
		h.style.setProperty('--rm-cc-banner-h', space + 'px');
		if (space) {
			if (r.left < vw / 2) { h.classList.add('rm-cc-at-left'); }
			if (r.right > vw / 2) { h.classList.add('rm-cc-at-right'); }
		}
	}

	function watchSpace(on) {
		if (on) {
			bannerSpace();
			if (!spaceObserver && w.ResizeObserver && root) {
				spaceObserver = new w.ResizeObserver(bannerSpace);
				Array.prototype.forEach.call(root.querySelectorAll('[data-rm-view="banner"], [data-rm-view="info"]'), function (el) { spaceObserver.observe(el); });
			}
			w.addEventListener('resize', bannerSpace);
		} else {
			if (spaceObserver) { spaceObserver.disconnect(); spaceObserver = null; }
			w.removeEventListener('resize', bannerSpace);
			bannerSpace();
		}
	}

	function showBanner() {
		if (!root) {
			return;
		}
		root.hidden = false;
		show(c.infoOnly ? 'info' : 'banner', true);
		show(c.infoOnly ? 'banner' : 'info', false);
		show('overlay', c.layout === 'modal');
		root.classList.add('rm-cc-open');
		d.documentElement.classList.add('rm-cc-open');
		watchSpace(true);
	}

	function closeAll() {
		if (!root) {
			return;
		}
		['banner', 'info', 'prefs', 'overlay'].forEach(function (n) {
			show(n, false);
		});
		root.classList.remove('rm-cc-open');
		d.documentElement.classList.remove('rm-cc-open');
		watchSpace(false);
	}

	function renderId() {
		var p = root ? root.querySelector('.rm-cc-id') : null;
		if (p) {
			p.textContent = state ? (p.getAttribute('data-rm-label') || '') + ' ' + state.id : '';
			p.hidden = !state;
		}
	}

	function open() {
		var dialog = view('prefs');
		if (!dialog) {
			return;
		}
		if (!dialog.hidden) {
			return;
		}
		opener = d.activeElement && d.activeElement !== d.body ? d.activeElement : null;
		root.hidden = false;
		show('banner', false);
		show('info', false);
		show('overlay', true);
		OPT.forEach(function (k) {
			var s = dialog.querySelector('[data-rm-switch="' + k + '"]');
			if (s) {
				s.setAttribute('aria-checked', has(k) ? 'true' : 'false');
			}
		});
		renderId();
		dialog.hidden = false;
		d.documentElement.classList.add('rm-cc-prefs-open');
		var first = dialog.querySelector(FOCUSABLE);
		(first || dialog).focus();
	}

	function closePrefs() {
		show('prefs', false);
		show('overlay', false);
		d.documentElement.classList.remove('rm-cc-prefs-open');
		if (!state) {
			showBanner();
		}
		var target = opener && d.contains(opener) ? opener : null;
		if (!target && !state) {
			var v = view(c.infoOnly ? 'info' : 'banner');
			target = v ? v.querySelector('button') : null;
		}
		if (target) {
			target.focus();
		}
		opener = null;
	}

	function readSwitches() {
		var out = {};
		OPT.forEach(function (k) {
			var s = root.querySelector('[data-rm-switch="' + k + '"]');
			out[k] = !!s && s.getAttribute('aria-checked') === 'true';
		});
		return out;
	}

	function onAction(name) {
		switch (name) {
			case 'accept':
				choose(all(true), 'banner');
				break;
			case 'reject':
				choose(all(false), 'banner');
				break;
			case 'close':
				choose(all(false), 'close');
				break;
			case 'ok':
				choose(all(false), 'info');
				break;
			case 'customize':
				open();
				break;
			case 'accept-all':
				choose(all(true), 'preferences');
				break;
			case 'reject-all':
				choose(all(false), 'preferences');
				break;
			case 'save':
				choose(readSwitches(), 'preferences');
				break;
			case 'prefs-close':
				closePrefs();
				break;
		}
	}

	function trap(e) {
		var dialog = view('prefs');
		if (!dialog || dialog.hidden) {
			return;
		}
		// The Accessibility Toolkit panel may be used over the preferences (e.g. to enlarge them).
		if (e.target && e.target.closest && e.target.closest('#rm-a11y')) {
			return;
		}
		if (e.key === 'Escape' || e.key === 'Esc') {
			e.preventDefault();
			closePrefs();
			return;
		}
		if (e.key !== 'Tab') {
			return;
		}
		var items = Array.prototype.filter.call(dialog.querySelectorAll(FOCUSABLE), function (el) {
			return !el.closest('[hidden]');
		});
		if (!items.length) {
			e.preventDefault();
			return;
		}
		var first = items[0];
		var last = items[items.length - 1];
		if (e.shiftKey && (d.activeElement === first || !dialog.contains(d.activeElement))) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && (d.activeElement === last || !dialog.contains(d.activeElement))) {
			e.preventDefault();
			first.focus();
		}
	}

	function isOpener(el) {
		if (!el || !el.closest) {
			return null;
		}
		var a = el.closest('a[href]');
		if (a && /#preferenze-cookie$/.test(a.getAttribute('href'))) {
			return a;
		}
		return el.closest('.rm-open-cookie-preferences');
	}

	d.addEventListener('click', function (e) {
		var t = e.target;
		if (!t || !t.closest) {
			return;
		}
		var act = t.closest('[data-rm-action]');
		if (act && root && root.contains(act)) {
			e.preventDefault();
			onAction(act.getAttribute('data-rm-action'));
			return;
		}
		var sw = t.closest('[data-rm-switch]');
		if (sw && root && root.contains(sw)) {
			sw.setAttribute('aria-checked', sw.getAttribute('aria-checked') === 'true' ? 'false' : 'true');
			return;
		}
		var load = t.closest('[data-rm-load]');
		if (load) {
			e.preventDefault();
			var cats = state ? bools(state.cats) : {};
			cats[load.getAttribute('data-rm-load')] = true;
			choose(cats, 'placeholder');
			return;
		}
		var op = isOpener(t);
		if (op) {
			e.preventDefault();
			open();
		}
	});

	d.addEventListener('keydown', trap);

	w.addEventListener('hashchange', function () {
		if (w.location.hash === '#preferenze-cookie') {
			open();
		}
	});

	/* ---------- public API ---------- */

	w.rmConsent = {
		get: function () {
			return state ? JSON.parse(JSON.stringify(state)) : null;
		},
		has: has,
		acceptAll: function () {
			choose(all(true), 'preferences');
		},
		rejectAll: function () {
			choose(all(false), 'preferences');
		},
		save: function (cats) {
			var next = state ? bools(state.cats) : {};
			cats = cats || {};
			OPT.forEach(function (k) {
				if (Object.prototype.hasOwnProperty.call(cats, k)) {
					next[k] = !!cats[k];
				}
			});
			choose(next, 'preferences');
		},
		open: open,
		on: function (event, cb) {
			if (event === 'change' && typeof cb === 'function') {
				listeners.push(cb);
			}
		}
	};

	/* ---------- start ---------- */

	if (c.scan) {
		// Site analysis: no banner and no choice to store; 'accept' runs everything.
		if (state) {
			applyConsent();
		} else {
			updatePlaceholders();
		}
		return;
	}
	if (root) {
		root.hidden = false;
	}
	if (state) {
		closeAll();
		applyConsent();
	} else {
		// No valid choice (first visit, new revision, damaged cookie): WP Consent API
		// cookies from an earlier choice must not keep allowing tracking meanwhile.
		tellWpConsent();
		updatePlaceholders();
		showBanner();
	}
	renderId();
	if (w.location.hash === '#preferenze-cookie') {
		open();
	}
})(window, document);
