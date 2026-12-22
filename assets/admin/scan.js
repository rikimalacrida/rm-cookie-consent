/* RM Cookie Consent: site analysis, run in the administrator's browser.
 * Each page opens twice in a small preview frame (scan mode "deny", then "accept");
 * the results go to rm-cc/v1/scan, which judges and saves them. */
(function (w, d) {
	'use strict';

	var c = w.rmCcScan;
	var start = d.getElementById('rm-cc-scan-start');
	if (!c || !start) {
		return;
	}
	var status = d.getElementById('rm-cc-scan-status');
	var preview = d.getElementById('rm-cc-scan-preview');
	var homeHost = new URL(c.home).host;

	function say(text) {
		status.textContent = text;
	}

	function fmt(text, args) {
		return String(text).replace(/%(\d)\$[sd]/g, function (m, n) {
			return String(args[n - 1]);
		});
	}

	function unique(list) {
		return list.filter(function (v, i) {
			return v && list.indexOf(v) === i;
		});
	}

	function chosenUrls() {
		var list = [];
		var foreign = false;
		Array.prototype.forEach.call(d.querySelectorAll('input[name="rm_cc_scan_page"]:checked'), function (el) {
			list.push(el.value);
		});
		d.getElementById('rm-cc-scan-extra').value.split(/\s+/).forEach(function (line) {
			if (!line) {
				return;
			}
			try {
				var u = new URL(line, c.home);
				if (u.host !== homeHost || !/^https?:$/.test(u.protocol)) {
					foreign = true;
				} else {
					list.push(u.href);
				}
			} catch (e) {
				foreign = true;
			}
		});
		return { urls: unique(list).slice(0, c.max), foreign: foreign };
	}

	function scanUrl(url, mode) {
		var u = new URL(url);
		u.searchParams.set('rm_cc_scan', c.token);
		u.searchParams.set('rm_cc_scan_mode', mode);
		return u.href;
	}

	function external(urls) {
		return unique(urls.filter(function (url) {
			try {
				var u = new URL(url);
				return /^https?:$/.test(u.protocol) && u.host !== homeHost;
			} catch (e) {
				return false;
			}
		}));
	}

	/* Open one page in one mode and collect what it did. */
	function pass(url, mode) {
		return new Promise(function (resolve) {
			var frame = d.createElement('iframe');
			var done = false;
			frame.setAttribute('aria-hidden', 'true');
			frame.setAttribute('tabindex', '-1');
			var timer = setTimeout(finish, 25000);

			function finish() {
				if (done) {
					return;
				}
				done = true;
				clearTimeout(timer);
				var out = { ok: false, services: [], files: [], cookies: [] };
				try {
					var win = frame.contentWindow;
					var doc = win.document;
					if (doc && new URL(doc.location.href).host === homeHost) {
						out.ok = true;
						Array.prototype.forEach.call(doc.querySelectorAll('[data-rm-service]'), function (el) {
							out.services.push(el.getAttribute('data-rm-service'));
						});
						if (win.performance && win.performance.getEntriesByType) {
							win.performance.getEntriesByType('resource').forEach(function (e) {
								out.files.push(e.name);
							});
						}
						Array.prototype.forEach.call(doc.querySelectorAll('iframe[src]'), function (f) {
							out.files.push(f.src);
						});
						out.cookies = doc.cookie ? doc.cookie.split('; ').map(function (p) {
							return p.split('=')[0];
						}) : [];
					}
				} catch (e) {
					out.ok = false;
				}
				out.services = unique(out.services);
				frame.src = 'about:blank';
				resolve(out);
			}

			frame.addEventListener('load', function () {
				if (frame.src === 'about:blank' || done) {
					return;
				}
				// Let late scripts run, then scroll so lazy content loads too.
				setTimeout(function () {
					var steps = 0;
					var scroll = setInterval(function () {
						steps++;
						try {
							var doc = frame.contentWindow.document.documentElement;
							frame.contentWindow.scrollTo(0, (doc.scrollHeight * steps) / 3);
						} catch (e) {
							steps = 3;
						}
						if (steps >= 3) {
							clearInterval(scroll);
							setTimeout(finish, 1000);
						}
					}, 300);
				}, 2000);
			});
			// src before insertion: no load event for an initial blank document.
			frame.src = scanUrl(url, mode);
			preview.textContent = '';
			preview.appendChild(frame);
			preview.hidden = false;
		});
	}

	async function run() {
		var chosen = chosenUrls();
		if (chosen.foreign) {
			say(c.texts.foreign);
			return;
		}
		if (!chosen.urls.length) {
			say(c.texts.none);
			return;
		}
		start.disabled = true;
		var pages = [];
		var cookies = [];
		var skipped = [];
		for (var i = 0; i < chosen.urls.length; i++) {
			var url = chosen.urls[i];
			var path = new URL(url).pathname;
			say(fmt(c.texts.progress, [i + 1, chosen.urls.length, path]) + ' — ' + c.texts.deny);
			var before = await pass(url, 'deny');
			if (!before.ok) {
				skipped.push(url);
				continue;
			}
			say(fmt(c.texts.progress, [i + 1, chosen.urls.length, path]) + ' — ' + c.texts.accept);
			var after = await pass(url, 'accept');
			if (!after.ok) {
				// Without the second pass the page would look free of services and cookies.
				skipped.push(url);
				continue;
			}
			cookies = cookies.concat(before.cookies, after.cookies);
			pages.push({ url: url, services: before.services, before: external(before.files), after: external(after.files) });
		}
		preview.hidden = true;
		preview.textContent = '';
		say(c.texts.saving);
		try {
			var res = await w.fetch(c.rest, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': c.nonce },
				body: JSON.stringify({ pages: pages, cookies: unique(cookies), skipped: skipped })
			});
			if (!res.ok) {
				throw new Error(String(res.status));
			}
			w.location.reload();
		} catch (e) {
			say(c.texts.failed);
			start.disabled = false;
		}
	}

	start.addEventListener('click', run);
})(window, document);
