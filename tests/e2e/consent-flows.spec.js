'use strict';
// Complete consent flows on a page with trackers added like real sites do (tests/e2e/fixtures/trackers.php).
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const { BASE, wp, php, setSettings, newPage } = require('./helpers');

const MU_DIR = '/home/user/wp-env/wordpress/wp-content/mu-plugins';
const MU = path.join(MU_DIR, 'rm-e2e-trackers.php');
const SITE = new URL(BASE).host;
const TRACKERS = /googletagmanager\.com|facebook\.net|facebook\.com\/tr|hotjar\.com|youtube\.com/;

let browser;
let postId;
let postUrl;

function muOn() {
  fs.mkdirSync(MU_DIR, { recursive: true });
  if (!fs.existsSync(MU)) fs.symlinkSync(path.join(__dirname, 'fixtures', 'trackers.php'), MU);
}
function muOff() {
  if (fs.existsSync(MU)) fs.unlinkSync(MU);
}

const ALL = ['ga4', 'meta_pixel', 'hotjar', 'youtube'];

test.before(async () => {
  browser = await chromium.launch();
  muOn();
  setSettings({ blocking: { enabled_services: ALL } });
  postId = wp(['post', 'create', '--user=admin', '--post_status=publish', '--post_title=Flows', '--post_content=Hello', '--porcelain']).trim();
  postUrl = BASE + '/?p=' + postId;
  wp(['option', 'delete', 'rm_cc_detected']);
});

test.after(async () => {
  await browser.close();
  muOff();
  wp(['post', 'delete', postId, '--force']);
  wp(['option', 'delete', 'rm_cc_detected']);
  setSettings({});
});

/** A visitor whose external requests are recorded and answered locally (nothing leaves the machine). */
async function visitor(opts) {
  const { context, page } = await newPage(browser, opts);
  const external = [];
  await context.route('**/*', (route) => {
    const url = route.request().url();
    if (new URL(url).host === SITE) return route.continue();
    external.push(url);
    const js = /\.js(\?|$)|gtag\/js|fbevents|hotjar-/.test(url);
    return route.fulfill({ status: 200, contentType: js ? 'application/javascript' : 'text/html', body: '' });
  });
  return { context, page, external, trackers: () => external.filter((u) => TRACKERS.test(u)) };
}

async function banner(page) {
  await page.waitForSelector('[data-rm-view="banner"]:not([hidden])', { timeout: 5000 });
}

async function settle(page) {
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.waitForTimeout(300);
}

test('no tracker request before consent', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await settle(v.page);
  assert.deepStrictEqual(v.trackers(), []);
  assert.strictEqual(await v.page.evaluate(() => window.rmE2E), undefined, 'no tracker code ran');
  await v.context.close();
});

test('accept all loads trackers in order', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await v.page.click('[data-rm-action="accept"]');
  await v.page.waitForFunction(() => (window.rmE2E || []).length === 3, null, { timeout: 5000 });
  assert.deepStrictEqual(await v.page.evaluate(() => window.rmE2E), ['ga4', 'meta', 'hotjar'], 'page order kept');
  await settle(v.page);
  const t = v.trackers();
  const at = (re) => t.findIndex((u) => re.test(u));
  assert.ok(at(/gtag\/js/) >= 0 && at(/fbevents/) >= 0 && at(/hotjar-/) >= 0 && at(/youtube\.com\/embed/) >= 0, t.join('\n'));
  assert.ok(at(/gtag\/js/) < at(/fbevents/) && at(/fbevents/) < at(/hotjar-/), 'GA4, then Meta, then Hotjar');
  assert.ok(!t.some((u) => /facebook\.com\/tr.*noscript/.test(u)), 'noscript pixel removed');
  await v.context.close();
});

test('reject loads none and banner does not reappear on next page', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await v.page.click('[data-rm-action="reject"]');
  await settle(v.page);
  await v.page.goto(BASE + '/');
  await settle(v.page);
  assert.strictEqual(await v.page.locator('[data-rm-view="banner"]:not([hidden])').count(), 0);
  assert.deepStrictEqual(v.trackers(), []);
  await v.context.close();
});

test('X button equals reject', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await v.page.click('#rm-cc [data-rm-action="close"]');
  await settle(v.page);
  const state = await v.page.evaluate(() => window.rmConsent.get().cats);
  assert.deepStrictEqual(JSON.parse(JSON.stringify(state)), { preferences: 0, statistics: 0, marketing: 0 });
  assert.deepStrictEqual(v.trackers(), []);
  await v.context.close();
});

test('preferences: only statistics loads GA4 not Meta', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await v.page.click('[data-rm-action="customize"]');
  await v.page.waitForSelector('[data-rm-view="prefs"]:not([hidden])');
  for (const cat of ['preferences', 'statistics', 'marketing']) {
    assert.strictEqual(await v.page.locator('[data-rm-switch="' + cat + '"]').isChecked(), false, cat + ' off by default');
  }
  await v.page.click('[data-rm-switch="statistics"]');
  await v.page.click('[data-rm-action="save"]');
  await v.page.waitForFunction(() => (window.rmE2E || []).includes('ga4'));
  await settle(v.page);
  const t = v.trackers();
  assert.ok(t.some((u) => /gtag\/js/.test(u)));
  assert.ok(t.some((u) => /hotjar/.test(u)), 'Hotjar is statistics');
  assert.ok(!t.some((u) => /facebook|youtube/.test(u)), t.join('\n'));
  await v.context.close();
});

test('reopen via footer link #preferenze-cookie', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await v.page.click('[data-rm-action="reject"]');
  await v.page.click('.e2e-footer a');
  await v.page.waitForSelector('[data-rm-view="prefs"]:not([hidden])');
  await v.context.close();
});

test('youtube placeholder accept-and-load', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await v.page.click('[data-rm-action="reject"]');
  const ph = v.page.locator('.rm-cc-placeholder');
  await ph.first().waitFor();
  assert.match(await ph.first().textContent(), /YouTube/);
  await ph.first().locator('[data-rm-load]').click();
  await v.page.waitForSelector('#e2e-yt[src*="youtube.com/embed"]');
  await settle(v.page);
  assert.ok(v.trackers().some((u) => /youtube\.com\/embed/.test(u)));
  assert.ok(!v.trackers().some((u) => /gtag|hotjar/.test(u)), 'only marketing was granted');
  await v.context.close();
});

test('returning visitor after force reconsent sees banner', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await v.page.click('[data-rm-action="accept"]');
  await settle(v.page);
  php('\\RM\\CookieConsent\\Services::force_reconsent();');
  await v.page.goto(postUrl);
  await banner(v.page);
  await settle(v.page);
  assert.strictEqual(await v.page.evaluate(() => window.rmE2E), undefined, 'old consent no longer runs trackers');
  await v.context.close();
});

test('page cache simulation', async () => {
  // Visitor A accepts; the HTML served to A afterwards is what a page cache would store.
  const a = await visitor();
  await a.page.goto(postUrl);
  await banner(a.page);
  await a.page.click('[data-rm-action="accept"]');
  await settle(a.page);
  const res = await a.page.goto(postUrl);
  const cached = await res.text();
  await a.context.close();
  // Visitor B gets that cached HTML.
  const b = await visitor();
  await b.context.route(postUrl, (route) => route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: cached }));
  await b.page.goto(postUrl);
  await banner(b.page);
  await settle(b.page);
  assert.deepStrictEqual(b.trackers(), []);
  assert.strictEqual(await b.page.evaluate(() => window.rmE2E), undefined);
  await b.context.close();
});

test('consent logged', async () => {
  const v = await visitor();
  await v.page.goto(postUrl);
  await banner(v.page);
  await v.page.click('[data-rm-action="reject"]');
  const id = await v.page.evaluate(() => window.rmConsent.get().id);
  await settle(v.page);
  await v.context.close();
  const row = JSON.parse(php("echo wp_json_encode( \\RM\\CookieConsent\\ConsentLog::query( array( 'consent_id' => '" + id + "' ) )['items'][0] ?? null );"));
  assert.ok(row, 'row stored');
  assert.strictEqual(row.method, 'banner');
  assert.strictEqual(row.accepted, 'necessary');
  assert.match(row.ip, /\.0$|::$/);
  // And the admin page shows it.
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  await page.goto(BASE + '/wp-admin/admin.php?page=rm-cc-log&s=' + id);
  const text = await page.locator('table.wp-list-table tbody').textContent();
  assert.match(text, new RegExp(id));
  assert.match(text, /Banner/);
  await context.close();
});

test('JS disabled: no tracker requests', async () => {
  const v = await visitor({ javaScriptEnabled: false });
  await v.page.goto(postUrl);
  await settle(v.page);
  assert.deepStrictEqual(v.trackers(), []);
  await v.context.close();
});

test('newly detected service shows admin notice', async () => {
  setSettings({ blocking: { enabled_services: ['ga4'] } });
  wp(['option', 'delete', 'rm_cc_detected']);
  const v = await visitor();
  await v.page.goto(postUrl);
  await settle(v.page);
  await v.context.close();
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  await page.goto(BASE + '/wp-admin/');
  const notices = await page.locator('.notice').allTextContents();
  assert.ok(notices.some((n) => /Meta Pixel/.test(n)), notices.join(' | '));
  assert.ok(notices.some((n) => /Hotjar/.test(n)));
  assert.ok(!notices.some((n) => /Google Analytics/.test(n)), 'already active: no notice');
  await context.close();
  setSettings({ blocking: { enabled_services: ALL } });
});

test('plugin makes no requests to other domains', async () => {
  muOff();
  setSettings({});
  const hosts = async () => {
    const v = await visitor();
    await v.page.goto(postUrl);
    await settle(v.page);
    await v.page.reload();
    await settle(v.page);
    await v.context.close();
    return [...new Set(v.external.map((u) => new URL(u).host))].sort();
  };
  const withPlugin = await hosts();
  wp(['plugin', 'deactivate', 'rm-cookie-consent']);
  let without;
  try {
    without = await hosts();
  } finally {
    wp(['plugin', 'activate', 'rm-cookie-consent']);
  }
  // The plugin adds no host of its own; it only takes away what it blocks before consent.
  assert.deepStrictEqual(withPlugin.filter((h) => !without.includes(h)), [], 'no host added by the plugin');
  if (without.includes('fonts.googleapis.com')) {
    assert.ok(!withPlugin.includes('fonts.googleapis.com'), 'Google Fonts of the theme blocked before consent');
  }
  muOn();
  setSettings({ blocking: { enabled_services: ALL } });
});
