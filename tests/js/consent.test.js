'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { load, state, readCookie, visible, click, action, key } = require('./helpers');

const banner = (env) => env.d.querySelector('[data-rm-view="banner"]');
const info = (env) => env.d.querySelector('[data-rm-view="info"]');
const prefs = (env) => env.d.querySelector('[data-rm-view="prefs"]');
const sw = (env, cat) => env.d.querySelector('[data-rm-switch="' + cat + '"]');
const plain = (o) => JSON.parse(JSON.stringify(o)); // objects from the jsdom realm have other prototypes

test('shows banner when no cookie', () => {
  const env = load();
  assert.ok(visible(banner(env)));
  assert.ok(!visible(info(env)));
  assert.strictEqual(env.w.rmConsent.get(), null);
  assert.deepStrictEqual(env.errors, []);
});

test('hides banner when valid cookie with same revision', () => {
  const env = load({ cookie: state() });
  assert.ok(!visible(banner(env)));
  assert.strictEqual(env.w.rmConsent.has('statistics'), true);
  assert.strictEqual(env.w.rmConsent.has('marketing'), false);
  assert.strictEqual(env.w.rmConsent.has('necessary'), true);
  assert.ok(visible(env.d.querySelector('.rm-cc-launcher')), 'launcher stays available');
});

test('shows banner again when cookie revision is older', () => {
  const env = load({ cookie: state({ rev: 2 }) });
  assert.ok(visible(banner(env)));
  assert.strictEqual(env.w.rmConsent.get(), null);
});

test('malformed cookie treated as no consent', () => {
  for (const raw of ['%7Bnot json', encodeURIComponent('{"v":1,"rev":"x"}'), encodeURIComponent('{"v":1,"rev":3,"id":"a","ts":1,"cats":{"marketing":"yes"}}')]) {
    const env = load({ cookie: raw });
    assert.ok(visible(banner(env)), raw);
    assert.strictEqual(env.w.rmConsent.get(), null, raw);
    assert.deepStrictEqual(env.errors, [], raw);
  }
});

test('expired consent (older than configured days) shows banner', () => {
  const env = load({ cookie: state({ ts: Math.floor(Date.now() / 1000) - 200 * 86400 }) });
  assert.ok(visible(banner(env)));
});

test('accept sets all categories and logs with method banner', async () => {
  const env = load();
  click(env.w, action(env, 'accept'));
  const s = readCookie(env.w);
  assert.deepStrictEqual(s.cats, { preferences: 1, statistics: 1, marketing: 1 });
  assert.strictEqual(s.v, 1);
  assert.strictEqual(s.rev, 3);
  assert.strictEqual(s.snap, 7);
  assert.match(s.id, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
  assert.ok(!visible(banner(env)));
  assert.strictEqual(env.fetches.length, 1);
  const f = env.fetches[0];
  assert.strictEqual(f.url, env.config.logUrl);
  assert.strictEqual(f.init.method, 'POST');
  assert.strictEqual(f.init.keepalive, true);
  assert.strictEqual(f.init.headers['Content-Type'], 'application/json');
  assert.deepStrictEqual(f.body, { consent_id: s.id, categories: { preferences: true, statistics: true, marketing: true }, revision: 3, snapshot: 7, method: 'banner', url: 'https://www.example.org/page/' });
});

test('reject keeps only necessary', () => {
  const env = load();
  click(env.w, action(env, 'reject'));
  assert.deepStrictEqual(readCookie(env.w).cats, { preferences: 0, statistics: 0, marketing: 0 });
  assert.strictEqual(env.fetches[0].body.method, 'banner');
  assert.strictEqual(env.w.rmConsent.has('statistics'), false);
});

test('close button equals reject with method close', () => {
  const env = load();
  click(env.w, action(env, 'close'));
  assert.deepStrictEqual(readCookie(env.w).cats, { preferences: 0, statistics: 0, marketing: 0 });
  assert.strictEqual(env.fetches[0].body.method, 'close');
  assert.ok(!visible(banner(env)));
});

test('info-only banner ok button stores consent with method info and no optional categories', () => {
  const env = load({ config: { infoOnly: true } });
  assert.ok(visible(info(env)));
  assert.ok(!visible(banner(env)));
  click(env.w, action(env, 'ok'));
  assert.deepStrictEqual(readCookie(env.w).cats, { preferences: 0, statistics: 0, marketing: 0 });
  assert.strictEqual(env.fetches[0].body.method, 'info');
  assert.ok(!visible(info(env)));
});

test('preferences: all switches off on open except necessary', () => {
  const env = load();
  click(env.w, action(env, 'customize'));
  assert.ok(visible(prefs(env)));
  for (const cat of ['preferences', 'statistics', 'marketing']) {
    assert.strictEqual(sw(env, cat).getAttribute('aria-checked'), 'false', cat);
  }
  assert.strictEqual(sw(env, 'necessary'), null);
  assert.ok(env.d.querySelector('[data-rm-cat="necessary"] .rm-cc-always'));
});

test('preferences reflect the stored choice when reopened', () => {
  const env = load({ cookie: state() });
  env.w.rmConsent.open();
  assert.strictEqual(sw(env, 'statistics').getAttribute('aria-checked'), 'true');
  assert.strictEqual(sw(env, 'marketing').getAttribute('aria-checked'), 'false');
});

test('save from preferences stores selected categories', () => {
  const env = load();
  click(env.w, action(env, 'customize'));
  click(env.w, sw(env, 'statistics'));
  assert.strictEqual(sw(env, 'statistics').getAttribute('aria-checked'), 'true');
  click(env.w, action(env, 'save'));
  assert.deepStrictEqual(readCookie(env.w).cats, { preferences: 0, statistics: 1, marketing: 0 });
  assert.strictEqual(env.fetches[0].body.method, 'preferences');
  assert.ok(!visible(prefs(env)));
  assert.ok(!visible(banner(env)));
});

test('accept-all and reject-all in preferences', () => {
  let env = load();
  env.w.rmConsent.open();
  click(env.w, action(env, 'accept-all'));
  assert.deepStrictEqual(readCookie(env.w).cats, { preferences: 1, statistics: 1, marketing: 1 });
  assert.strictEqual(env.fetches[0].body.method, 'preferences');
  env = load();
  env.w.rmConsent.open();
  click(env.w, action(env, 'reject-all'));
  assert.deepStrictEqual(readCookie(env.w).cats, { preferences: 0, statistics: 0, marketing: 0 });
});

test('scripts activated in document order preserving attributes', async () => {
  const body =
    '<script type="text/plain" data-rm-src="https://cdn.example.com/a.js" data-rm-category="statistics" data-rm-service="ga4" id="ext"></script>' +
    '<script type="text/plain" data-rm-category="statistics" data-rm-service="ga4" id="inl">window.order = (window.order || []).concat("inline");</script>' +
    '<script type="text/plain" data-rm-type="module" data-rm-category="statistics" data-rm-service="ga4" id="mod" nonce="abc" data-extra="x" data-rm-src="https://cdn.example.com/m.js"></script>' +
    '<script type="text/plain" data-rm-category="marketing" data-rm-service="meta_pixel" id="mkt">window.marketingRan = true;</script>';
  const env = load({ body });
  env.w.rmConsent.save({ statistics: true });
  const ext = env.d.getElementById('ext');
  assert.strictEqual(ext.getAttribute('type'), null);
  assert.strictEqual(ext.getAttribute('src'), 'https://cdn.example.com/a.js');
  assert.strictEqual(ext.async, false);
  assert.strictEqual(ext.hasAttribute('data-rm-category'), false);
  assert.strictEqual(env.d.getElementById('inl').getAttribute('type'), 'text/plain', 'inline waits for the external script');
  assert.strictEqual(env.w.order, undefined);
  ext.dispatchEvent(new env.w.Event('load'));
  assert.deepStrictEqual(plain(env.w.order), ['inline']);
  const mod = env.d.getElementById('mod');
  assert.strictEqual(mod.getAttribute('type'), 'module');
  assert.strictEqual(mod.getAttribute('nonce'), 'abc');
  assert.strictEqual(mod.getAttribute('data-extra'), 'x');
  assert.strictEqual(mod.getAttribute('src'), 'https://cdn.example.com/m.js');
  assert.strictEqual(env.d.getElementById('mkt').getAttribute('type'), 'text/plain', 'marketing not granted');
  assert.strictEqual(env.w.marketingRan, undefined);
});

test('stored consent activates granted scripts on load', () => {
  const body = '<script type="text/plain" data-rm-category="statistics" data-rm-service="ga4">window.statsRan = true;</script>';
  const env = load({ body, cookie: state() });
  assert.strictEqual(env.w.statsRan, true);
});

test('iframe placeholder shown and accept-and-load grants category', () => {
  const body = '<div class="video"><iframe data-rm-src="https://www.youtube.com/embed/x" data-rm-category="marketing" data-rm-service="youtube" width="560" height="315" title="Video"></iframe></div>';
  const env = load({ body, cookie: state() });
  const ph = env.d.querySelector('.rm-cc-placeholder');
  assert.ok(ph, 'placeholder inserted');
  assert.match(ph.textContent, /provided by YouTube/);
  const btn = ph.querySelector('button');
  assert.strictEqual(btn.textContent, 'Accept and load');
  click(env.w, btn);
  const iframe = env.d.querySelector('.video iframe');
  assert.strictEqual(iframe.getAttribute('src'), 'https://www.youtube.com/embed/x');
  assert.strictEqual(env.d.querySelector('.rm-cc-placeholder'), null);
  const s = readCookie(env.w);
  assert.deepStrictEqual(s.cats, { preferences: 0, statistics: 1, marketing: 1 }, 'keeps earlier choices, adds the category');
  assert.strictEqual(env.fetches[0].body.method, 'placeholder');
});

test('consent mode update called with mapping', () => {
  const env = load();
  env.w.rmConsent.save({ statistics: true });
  const update = env.w.gtagCalls.find((c) => c[0] === 'consent' && c[1] === 'update');
  assert.ok(update);
  assert.deepStrictEqual(plain(update[2]), { functionality_storage: 'denied', personalization_storage: 'denied', analytics_storage: 'granted', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' });
  const def = env.w.dataLayer.find((c) => c[0] === 'consent' && c[1] === 'default');
  assert.strictEqual(def[2].security_storage, 'granted');
  assert.strictEqual(def[2].analytics_storage, 'denied');
});

test('wp consent api called when present', () => {
  const env = load({ wpConsent: true });
  env.w.rmConsent.save({ statistics: true });
  const last = (calls, cat) => calls.filter((c) => c[0] === cat).pop();
  assert.deepStrictEqual(last(env.w.wpConsentCalls, 'statistics'), ['statistics', 'allow']);
  assert.deepStrictEqual(last(env.w.wpConsentCalls, 'statistics-anonymous'), ['statistics-anonymous', 'allow']);
  assert.deepStrictEqual(last(env.w.wpConsentCalls, 'marketing'), ['marketing', 'deny']);
  assert.deepStrictEqual(last(env.w.wpConsentCalls, 'functional'), ['functional', 'allow']);
  assert.strictEqual(env.w.wp_consent_type, 'optin');
});

test('gpc forces marketing off by default', () => {
  const env = load({ gpc: true });
  assert.ok(visible(banner(env)));
  env.w.rmConsent.open();
  assert.strictEqual(sw(env, 'marketing').getAttribute('aria-checked'), 'false');
  env.w.rmConsent.acceptAll();
  assert.deepStrictEqual(readCookie(env.w).cats, { preferences: 1, statistics: 1, marketing: 0 });
});

test('revoking a granted category deletes known cookies and reloads', () => {
  const env = load({ cookie: state(), cookies: ['_ga=1; path=/', '_ga_ABC=1; path=/', '_ga=2; path=/; domain=.example.org', 'other=1; path=/'] });
  assert.match(env.d.cookie, /_ga=/);
  env.w.rmConsent.save({ statistics: false });
  assert.doesNotMatch(env.d.cookie, /(^|; )_ga=/);
  assert.doesNotMatch(env.d.cookie, /_ga_ABC=/);
  assert.match(env.d.cookie, /other=1/);
  assert.strictEqual(env.reloads.length, 1, 'page reloaded');
});

test('granting more does not reload', () => {
  const env = load({ cookie: state() });
  env.w.rmConsent.save({ statistics: true, marketing: true });
  assert.strictEqual(env.reloads.length, 0);
});

test('hash #preferenze-cookie and .rm-open-cookie-preferences open preferences', () => {
  let env = load({ hash: '#preferenze-cookie' });
  assert.ok(visible(prefs(env)));
  env = load({ body: '<a href="#preferenze-cookie" id="lnk">Cookie</a><span class="rm-open-cookie-preferences"><b id="inner">x</b></span>' });
  click(env.w, env.d.getElementById('lnk'));
  assert.ok(visible(prefs(env)));
  click(env.w, action(env, 'prefs-close'));
  assert.ok(!visible(prefs(env)));
  assert.ok(visible(banner(env)), 'banner back when no choice made yet');
  click(env.w, env.d.getElementById('inner'));
  assert.ok(visible(prefs(env)));
});

test('dialog traps focus and Escape closes returning focus to opener', () => {
  const env = load({ cookie: state() });
  const opener = env.d.getElementById('opener');
  opener.focus();
  env.w.rmConsent.open();
  const dialog = prefs(env);
  assert.ok(dialog.contains(env.d.activeElement), 'focus moved into dialog');
  const focusables = dialog.querySelectorAll('button');
  const last = focusables[focusables.length - 1];
  last.focus();
  key(env.w, last, 'Tab');
  assert.strictEqual(env.d.activeElement, focusables[0], 'Tab from last wraps to first');
  key(env.w, focusables[0], 'Tab', true);
  assert.strictEqual(env.d.activeElement, last, 'Shift+Tab from first wraps to last');
  key(env.w, last, 'Escape');
  assert.ok(!visible(dialog));
  assert.strictEqual(env.d.activeElement, opener);
});

test('consent id shown in preferences after choice', () => {
  const env = load();
  env.w.rmConsent.rejectAll();
  env.w.rmConsent.open();
  const p = env.d.querySelector('.rm-cc-id');
  assert.ok(p.textContent.indexOf(readCookie(env.w).id) !== -1);
  assert.ok(visible(p));
});

test('change event and on() listeners', () => {
  const env = load();
  const seen = [];
  env.d.addEventListener('rm:consent', (e) => seen.push(e.detail));
  const cbs = [];
  env.w.rmConsent.on('change', (d) => cbs.push(d));
  env.w.rmConsent.acceptAll();
  assert.strictEqual(seen.length, 1);
  assert.deepStrictEqual(plain(seen[0].categories), { necessary: true, preferences: true, statistics: true, marketing: true });
  assert.strictEqual(seen[0].first, true);
  assert.strictEqual(cbs.length, 1);
  env.w.rmConsent.acceptAll();
  assert.strictEqual(seen[1].first, false);
});

test('cookie attributes', () => {
  const env = load();
  let written = '';
  const desc = Object.getOwnPropertyDescriptor(env.w.Document.prototype, 'cookie');
  Object.defineProperty(env.d, 'cookie', { configurable: true, get() { return desc.get.call(env.d); }, set(v) { if (v.indexOf('rm_consent=') === 0) written = v; desc.set.call(env.d, v); } });
  env.w.rmConsent.rejectAll();
  assert.match(written, /; path=\//);
  assert.match(written, /; max-age=15552000/);
  assert.match(written, /; SameSite=Lax/);
  assert.match(written, /; Secure/);
});

test('banner space exposed on html for other fixed widgets while the banner is open', () => {
  const env = load({ bannerRect: { top: 560, left: 16, width: 420, height: 224 } });
  const h = env.d.documentElement;
  assert.ok(h.classList.contains('rm-cc-open'));
  assert.strictEqual(h.style.getPropertyValue('--rm-cc-banner-h'), '240px', 'from the banner top to the viewport bottom');
  assert.ok(h.classList.contains('rm-cc-at-left'));
  assert.ok(!h.classList.contains('rm-cc-at-right'));
  click(env.w, action(env, 'reject'));
  assert.ok(!h.classList.contains('rm-cc-open'));
  assert.strictEqual(h.style.getPropertyValue('--rm-cc-banner-h'), '');
  assert.ok(!h.classList.contains('rm-cc-at-left'));
});

test('full-width bar covers both corners, a centred modal covers none', () => {
  const bar = load({ bannerRect: { top: 700, left: 0, width: 1280, height: 100 } });
  const hb = bar.d.documentElement;
  assert.strictEqual(hb.style.getPropertyValue('--rm-cc-banner-h'), '100px');
  assert.ok(hb.classList.contains('rm-cc-at-left') && hb.classList.contains('rm-cc-at-right'));
  const modal = load({ bannerRect: { top: 250, left: 380, width: 520, height: 300 } });
  const hm = modal.d.documentElement;
  assert.strictEqual(hm.style.getPropertyValue('--rm-cc-banner-h'), '0px');
  assert.ok(!hm.classList.contains('rm-cc-at-left') && !hm.classList.contains('rm-cc-at-right'));
});

test('a newer revision than the page (cached page) is accepted, an older one is not', () => {
  const env = load({ cookie: state({ rev: 4 }) });
  assert.ok(!visible(banner(env)), 'consent given on a fresher page counts on a cached one');
  assert.strictEqual(env.w.rmConsent.has('statistics'), true);
});

test('wp consent api told to deny while the banner asks again', () => {
  const env = load({ wpConsent: true, cookie: state({ rev: 2 }) });
  assert.ok(visible(banner(env)));
  const calls = plain(env.w.wpConsentCalls);
  for (const cat of ['preferences', 'statistics', 'statistics-anonymous', 'marketing']) {
    assert.deepStrictEqual(calls.find((c) => c[0] === cat), [cat, 'deny'], cat);
  }
});

test('focus trap lets the accessibility panel take focus', () => {
  const env = load({ body: '<div id="rm-a11y"><button id="a11y-btn">A</button><button id="a11y-btn2">B</button></div>' });
  click(env.w, action(env, 'customize'));
  const btn = env.d.getElementById('a11y-btn');
  btn.focus();
  const e = new env.w.KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
  btn.dispatchEvent(e);
  assert.strictEqual(e.defaultPrevented, false, 'Tab inside the accessibility panel is not intercepted');
  assert.strictEqual(env.d.activeElement, btn);
  const esc = new env.w.KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });
  btn.dispatchEvent(esc);
  assert.ok(visible(prefs(env)), 'Escape in the accessibility panel does not close the cookie preferences');
});

test('elementor lightbox video replaced by a placeholder until consent', () => {
  const body = '<div class="elementor-wrapper"><div class="elementor-custom-embed-image-overlay" id="ov" data-elementor-open-lightbox="yes" data-rm-lightbox="marketing" data-rm-service="youtube"><img alt=""></div></div>';
  const env = load({ body });
  const ov = env.d.getElementById('ov');
  assert.strictEqual(ov.style.display, 'none', 'the click target that opens the video is hidden');
  const ph = ov.previousElementSibling;
  assert.ok(ph && ph.className === 'rm-cc-placeholder');
  click(env.w, ph.querySelector('[data-rm-load]'));
  assert.strictEqual(ov.style.display, '');
  assert.strictEqual(env.d.querySelectorAll('.rm-cc-placeholder').length, 0);
});

test('google fonts stylesheets and styles stay inert until preferences are granted', () => {
  const body =
    '<link id="gf" rel="stylesheet" media="all" data-rm-href="https://fonts.googleapis.com/css?family=Roboto" data-rm-category="preferences" data-rm-service="google_fonts">' +
    '<style id="gs" type="text/plain" media="screen" data-rm-category="preferences" data-rm-service="google_fonts">@import url(https://fonts.googleapis.com/css2?family=Lato);</style>';
  const env = load({ body });
  assert.strictEqual(env.d.getElementById('gf').getAttribute('href'), null);
  env.w.rmConsent.save({ statistics: true });
  assert.strictEqual(env.d.getElementById('gf').getAttribute('href'), null, 'statistics does not load fonts');
  env.w.rmConsent.save({ preferences: true });
  const link = env.d.getElementById('gf');
  assert.strictEqual(link.getAttribute('href'), 'https://fonts.googleapis.com/css?family=Roboto');
  assert.strictEqual(link.hasAttribute('data-rm-href'), false);
  assert.strictEqual(link.getAttribute('media'), 'all');
  const style = env.d.getElementById('gs');
  assert.strictEqual(style.getAttribute('type'), null, 'live style element');
  assert.strictEqual(style.getAttribute('media'), 'screen');
  assert.strictEqual(style.textContent, '@import url(https://fonts.googleapis.com/css2?family=Lato);');
  assert.strictEqual(style.hasAttribute('data-rm-category'), false);
});

test('stored consent loads google fonts at page load', () => {
  const body = '<link id="gf" rel="stylesheet" data-rm-href="https://fonts.googleapis.com/css?family=Roboto" data-rm-category="preferences" data-rm-service="google_fonts">';
  const env = load({ body, cookie: state({ cats: { preferences: 1, statistics: 0, marketing: 0 } }) });
  assert.strictEqual(env.d.getElementById('gf').getAttribute('href'), 'https://fonts.googleapis.com/css?family=Roboto');
});

test('scan mode "accept": everything runs, no banner, nothing stored or logged', () => {
  const body =
    '<script type="text/plain" data-rm-category="marketing" data-rm-service="meta_pixel">window.mktRan = true;</script>' +
    '<link id="gf" rel="stylesheet" data-rm-href="https://fonts.googleapis.com/css?family=Roboto" data-rm-category="preferences" data-rm-service="google_fonts">';
  const env = load({ body, config: { scan: 'accept' }, gpc: true });
  assert.strictEqual(env.w.mktRan, true);
  assert.ok(env.d.getElementById('gf').getAttribute('href'));
  assert.strictEqual(visible(env.d.querySelector('[data-rm-view="banner"]')), false);
  assert.strictEqual(readCookie(env.w), null);
  assert.strictEqual(env.fetches.length, 0);
  const update = env.w.dataLayer.filter((a) => a[0] === 'consent' && a[1] === 'update');
  assert.strictEqual(update.length > 0, true, 'consent mode granted');
});

test('scan mode "deny": an earlier choice is ignored, placeholders shown, no banner', () => {
  const body =
    '<script type="text/plain" data-rm-category="statistics" data-rm-service="ga4">window.statsRan = true;</script>' +
    '<iframe data-rm-src="https://www.youtube.com/embed/x" data-rm-category="marketing" data-rm-service="youtube"></iframe>';
  const env = load({ body, config: { scan: 'deny' }, cookie: state({ cats: { preferences: 1, statistics: 1, marketing: 1 } }) });
  assert.strictEqual(env.w.statsRan, undefined);
  assert.ok(env.d.querySelector('.rm-cc-placeholder'));
  assert.strictEqual(visible(env.d.querySelector('[data-rm-view="banner"]')), false);
  assert.strictEqual(env.fetches.length, 0);
});

test('scan mode keeps every loaded file in the resource timing list', () => {
  const env = load({ config: { scan: 'deny' }, timingSpy: true });
  assert.deepStrictEqual(env.w.timingSizes, [5000]);
  const visitor = load({ timingSpy: true });
  assert.deepStrictEqual(visitor.w.timingSizes, [], 'untouched for visitors');
});

test('the floating button corner is flagged on <html> from the first script, for other floating buttons', () => {
  const left = load({ config: { floatingIcon: true, position: 'bottom-left' } });
  assert.ok(left.d.documentElement.classList.contains('rm-cc-launcher-left'));
  const right = load({ config: { floatingIcon: true, position: 'bottom-right' } });
  assert.ok(right.d.documentElement.classList.contains('rm-cc-launcher-right'));
  const off = load({ config: { floatingIcon: false, position: 'bottom-left' } });
  assert.ok(!/rm-cc-launcher-/.test(off.d.documentElement.className));
  const scan = load({ config: { floatingIcon: true, position: 'bottom-left', scan: 'deny' } });
  assert.ok(scan.d.documentElement.classList.contains('rm-cc-launcher-left'), 'harmless in scan mode');
});
