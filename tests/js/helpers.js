'use strict';
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM, VirtualConsole } = require('jsdom');

const ROOT = path.join(__dirname, '..', '..');
const HEAD_JS = fs.readFileSync(path.join(ROOT, 'assets/js/head.js'), 'utf8');
const CONSENT_JS = fs.readFileSync(path.join(ROOT, 'assets/js/consent.js'), 'utf8');
const FIXTURE = fs.readFileSync(path.join(__dirname, 'fixtures/page.html'), 'utf8');

function baseConfig(over) {
  return Object.assign({
    cookie: 'rm_consent', days: 180, revision: 3, snapshot: 7, layout: 'box', position: 'bottom-left',
    showClose: true, categories: ['necessary', 'preferences', 'statistics', 'marketing'],
    services: [
      { key: 'ga4', name: 'Google Analytics 4', category: 'statistics' },
      { key: 'youtube', name: 'YouTube', category: 'marketing' },
      { key: 'meta_pixel', name: 'Meta Pixel', category: 'marketing' }
    ],
    infoOnly: false, consentMode: true, adsDataRedaction: false, urlPassthrough: false, gpc: true,
    logUrl: 'https://www.example.org/wp-json/rm-cc/v1/consent', floatingIcon: true,
    texts: { placeholder: 'This content is provided by %s, which may use cookies.', placeholderButton: 'Accept and load' },
    cookiesByCategory: { preferences: [], statistics: ['_ga', '_ga_*'], marketing: ['_fbp'] }
  }, over || {});
}

function state(over) {
  return Object.assign({ v: 1, id: '0b6d1c5e-6b7a-4c4b-9a3e-2f1d0c9b8a71', rev: 3, snap: 7, cats: { preferences: 0, statistics: 1, marketing: 0 }, ts: Math.floor(Date.now() / 1000) }, over || {});
}

/**
 * Load a page with the plugin markup, head.js and consent.js.
 * opts: config, cookie (raw string value for rm_consent or object), cookies (array of raw cookie strings),
 * body (extra HTML before the plugin markup), gpc, wpConsent, gtag (bool, default true via head.js), hash.
 */
function load(opts) {
  opts = opts || {};
  const errors = [];
  const reloads = [];
  const vc = new VirtualConsole();
  vc.on('jsdomError', (e) => {
    if (/navigation/i.test(String(e && e.message))) { reloads.push(e); return; }
    errors.push(e);
  });
  vc.on('error', (e) => errors.push(e));
  const fetches = [];
  const config = baseConfig(opts.config);
  const cookieValue = opts.cookie === undefined ? null : (typeof opts.cookie === 'string' ? opts.cookie : encodeURIComponent(JSON.stringify(opts.cookie)));
  const html = '<!doctype html><html lang="it"><head>' +
    '<script id="rm-cc-config">window.rmConsentConfig=' + JSON.stringify(config) + ';</script>' +
    '<script id="rm-cc-head">' + HEAD_JS + '</script>' +
    '</head><body><button id="opener">open</button>' + (opts.body || '') + FIXTURE +
    '<script>' + CONSENT_JS + '</script></body></html>';
  const dom = new JSDOM(html, {
    url: 'https://www.example.org/page/' + (opts.hash || ''),
    runScripts: 'dangerously',
    pretendToBeVisual: true,
    virtualConsole: vc,
    beforeParse(w) {
      if (cookieValue !== null) { w.document.cookie = 'rm_consent=' + cookieValue + '; path=/'; }
      (opts.cookies || []).forEach((c) => { w.document.cookie = c; });
      w.fetch = (url, init) => { fetches.push({ url, init, body: init && init.body ? JSON.parse(init.body) : null }); return Promise.resolve({ ok: true }); };
      if (opts.gpc) { Object.defineProperty(w.navigator, 'globalPrivacyControl', { value: true, configurable: true }); }
      w.gtagCalls = [];
      if (opts.timingSpy) { w.timingSizes = []; w.performance.setResourceTimingBufferSize = (n) => w.timingSizes.push(n); }
      if (opts.wpConsent) { w.wpConsentCalls = []; w.wp_set_consent = (cat, val) => w.wpConsentCalls.push([cat, val]); }
      w.HTMLElement.prototype.scrollIntoView = function () {};
      if (opts.bannerRect) {
        // jsdom has no layout: give the banner and info views a box (viewport 1280 x 800).
        Object.defineProperty(w, 'innerWidth', { value: 1280, configurable: true });
        Object.defineProperty(w, 'innerHeight', { value: 800, configurable: true });
        const real = w.HTMLElement.prototype.getBoundingClientRect;
        w.HTMLElement.prototype.getBoundingClientRect = function () {
          const view = this.getAttribute('data-rm-view');
          if (view === 'banner' || view === 'info') {
            const r = opts.bannerRect;
            return { top: r.top, left: r.left, width: r.width, height: r.height, right: r.left + r.width, bottom: r.top + r.height, x: r.left, y: r.top };
          }
          return real.call(this);
        };
      }
    }
  });
  const w = dom.window;
  // Spy on gtag calls made after load (head.js already defined it).
  if (typeof w.gtag === 'function') {
    const orig = w.gtag;
    w.gtag = function () { w.gtagCalls.push(Array.from(arguments)); return orig.apply(this, arguments); };
  }
  return { dom, w, d: w.document, errors, reloads, fetches, config };
}

function readCookie(w) {
  const m = w.document.cookie.split('; ').find((c) => c.indexOf('rm_consent=') === 0);
  return m ? JSON.parse(decodeURIComponent(m.slice('rm_consent='.length))) : null;
}

function visible(el) {
  if (!el) return false;
  for (let n = el; n && n.nodeType === 1; n = n.parentElement) { if (n.hidden) return false; }
  return true;
}

function click(w, el) { el.dispatchEvent(new w.MouseEvent('click', { bubbles: true, cancelable: true })); }
function action(env, name) { return env.d.querySelector('[data-rm-action="' + name + '"]'); }
function key(w, target, k, shift) { target.dispatchEvent(new w.KeyboardEvent('keydown', { key: k, shiftKey: !!shift, bubbles: true, cancelable: true })); }

module.exports = { load, state, readCookie, visible, click, action, key, baseConfig };
