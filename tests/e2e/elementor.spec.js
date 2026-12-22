'use strict';
// Runs against the native test site with Elementor, Elementor Pro and Hello Elementor active.
const test = require('node:test');
const assert = require('node:assert');
const { chromium } = require('playwright');
const { BASE, wp, php, setSettings, newPage } = require('./helpers');

let browser;
let pageId;
let popupId;
let kitBackup;

const WIDGETS = [
  { id: 'b1', elType: 'widget', widgetType: 'rm-cookie-preferences-button', settings: { text: 'Gestisci cookie' } },
  { id: 'v1', elType: 'widget', widgetType: 'video', settings: { video_type: 'youtube', youtube_url: 'https://www.youtube.com/watch?v=aqz-KE-bpKQ' } },
  { id: 't1', elType: 'widget', widgetType: 'rm-cookie-table', settings: {} },
];

function elementorPage(type, title, widgets) {
  const data = Buffer.from(JSON.stringify([{ id: 'c1', elType: 'container', settings: {}, elements: widgets }])).toString('base64');
  return php(
    "wp_set_current_user( 1 ); $d = \\Elementor\\Plugin::$instance->documents->create( '" + type + "', array( 'post_title' => '" + title + "', 'post_status' => 'publish' ) );" +
    "$d->save( array( 'elements' => json_decode( base64_decode( '" + data + "' ), true ) ) ); echo $d->get_main_id();"
  ).trim();
}

const OURS = /rm-cookie-consent|rmConsent|rm-cc/;

test.before(async () => {
  browser = await chromium.launch();
  setSettings({ blocking: { enabled_services: ['youtube'] } });
  pageId = elementorPage('wp-page', 'Elementor test', WIDGETS);
  // Without an active licence Elementor Pro enables popups only on sites that already have one,
  // so the popup is seeded as a library post first (the licence is never activated here).
  popupId = php("echo wp_insert_post( array( 'post_type' => 'elementor_library', 'post_title' => 'Popup test', 'post_status' => 'publish', 'meta_input' => array( '_elementor_template_type' => 'popup', '_elementor_edit_mode' => 'builder' ) ) );").trim();
  const heading = Buffer.from(JSON.stringify([{ id: 'c2', elType: 'container', settings: {}, elements: [{ id: 'h1', elType: 'widget', widgetType: 'heading', settings: { title: 'Popup Pro' } }] }])).toString('base64');
  php("wp_set_current_user( 1 ); \\Elementor\\Plugin::$instance->documents->get( " + popupId + " )->save( array( 'elements' => json_decode( base64_decode( '" + heading + "' ), true ) ) );");
  php(
    "update_post_meta( " + popupId + ", '_elementor_popup_display_settings', array( 'triggers' => array( 'page_load' => 'yes', 'page_load_delay' => 0 ), 'timing' => array() ) );" +
    "\\ElementorPro\\Modules\\ThemeBuilder\\Module::instance()->get_conditions_manager()->save_conditions( " + popupId + ", array( array( 'type' => 'include', 'name' => 'general' ) ) );"
  );
  kitBackup = php("echo wp_json_encode( get_post_meta( get_option( 'elementor_active_kit' ), '_elementor_page_settings', true ) );");
  php(
    "$k = get_option( 'elementor_active_kit' ); $s = get_post_meta( $k, '_elementor_page_settings', true ); $s = is_array( $s ) ? $s : array();" +
    "$s['system_colors'] = array( array( '_id' => 'primary', 'title' => 'Primary', 'color' => '#C0392B' ), array( '_id' => 'secondary', 'title' => 'Secondary', 'color' => '#54595F' ), array( '_id' => 'text', 'title' => 'Text', 'color' => '#1E2A33' ), array( '_id' => 'accent', 'title' => 'Accent', 'color' => '#61CE70' ) );" +
    "update_post_meta( $k, '_elementor_page_settings', $s ); \\Elementor\\Plugin::$instance->files_manager->clear_cache();"
  );
});

test.after(async () => {
  await browser.close();
  wp(['post', 'delete', pageId, popupId, '--force']);
  php("$k = get_option( 'elementor_active_kit' ); update_post_meta( $k, '_elementor_page_settings', json_decode( '" + kitBackup.replace(/'/g, "\\'") + "', true ) ); \\Elementor\\Plugin::$instance->files_manager->clear_cache(); \\ElementorPro\\Modules\\ThemeBuilder\\Module::instance()->get_conditions_manager()->get_cache()->regenerate();");
  wp(['option', 'delete', 'rm_cc_detected']);
  setSettings({});
});

async function admin() {
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  return { context, page };
}

async function editor() {
  const a = await admin();
  const errors = [];
  a.page.on('pageerror', (e) => errors.push(String(e.stack || e)));
  a.page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text() + ' @ ' + (m.location().url || '')); });
  await a.page.goto(BASE + '/wp-admin/post.php?post=' + pageId + '&action=elementor', { timeout: 90000 });
  const frame = a.page.frameLocator('#elementor-preview-iframe');
  await frame.locator('.elementor-widget-rm-cookie-table').waitFor({ timeout: 90000 });
  return Object.assign(a, { frame, errors });
}

test('editor loads without banner and without console errors', async () => {
  const e = await editor();
  assert.strictEqual(await e.frame.locator('#rm-cc').count(), 0, 'no consent UI inside the editor preview');
  assert.strictEqual(await e.frame.locator('.rm-cc-placeholder').count(), 0, 'nothing blocked in the editor');
  assert.match(await e.frame.locator('.elementor-widget-rm-cookie-preferences-button a').textContent(), /Gestisci cookie/);
  assert.match(await e.frame.locator('.elementor-widget-rm-cookie-table').textContent(), /rm_consent/, 'table shows real data');
  const ours = e.errors.filter((x) => OURS.test(x));
  assert.deepStrictEqual(ours, []);
  await e.context.close();
});

test('widgets available in panel', async () => {
  const e = await editor();
  const search = e.page.locator('#elementor-panel-elements-search-input');
  await search.waitFor({ timeout: 30000 });
  await search.fill('cookie');
  for (const title of ['Cookie preferences button', 'Cookie table']) {
    await e.page.locator('#elementor-panel .elementor-element .title', { hasText: title }).first().waitFor({ timeout: 10000 });
  }
  await e.context.close();
});

test('button widget opens preferences on front', async () => {
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/?page_id=' + pageId);
  await page.waitForSelector('[data-rm-view="banner"]:not([hidden])');
  await page.locator('[data-rm-action="reject"]').click();
  await page.locator('.elementor-widget-rm-cookie-preferences-button a').click();
  await page.waitForSelector('[data-rm-view="prefs"]:not([hidden])');
  await context.close();
});

test('elementor video widget shows placeholder before consent', async () => {
  const { context, page } = await newPage(browser);
  const yt = [];
  const errors = [];
  page.on('request', (r) => { if (/youtube(-nocookie)?\.com/.test(r.url())) yt.push(r.url()); });
  page.on('pageerror', (e) => errors.push(String(e)));
  await page.goto(BASE + '/?page_id=' + pageId);
  await page.waitForLoadState('networkidle').catch(() => {});
  const widget = page.locator('.elementor-widget-video');
  assert.strictEqual(await widget.locator('.rm-cc-placeholder').count(), 1, 'placeholder in the video widget');
  assert.strictEqual(await widget.locator('iframe[src]').count(), 0);
  assert.deepStrictEqual(yt, [], 'no request to YouTube before consent');
  await Promise.all([
    page.waitForRequest(/youtube(-nocookie)?\.com\/embed\/aqz-KE-bpKQ/, { timeout: 5000 }),
    page.locator('[data-rm-action="accept"]').click(),
  ]);
  await widget.locator('iframe[src*="youtube"]').waitFor({ state: 'attached', timeout: 5000 });
  assert.deepStrictEqual(errors, []);
  await context.close();
  // Settings changes clear the Elementor element cache: with blocking off the video is a plain embed.
  setSettings({ blocking: { enabled_services: ['youtube'], auto_block: false } });
  const p2 = await newPage(browser);
  await p2.page.goto(BASE + '/?page_id=' + pageId);
  assert.strictEqual(await p2.page.locator('.elementor-widget-video .rm-cc-placeholder').count(), 0);
  await p2.context.close();
  setSettings({ blocking: { enabled_services: ['youtube'] } });
});

test('banner above Elementor Pro popup', async () => {
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/?page_id=' + pageId);
  const popup = page.locator('.elementor-popup-modal').first();
  await popup.waitFor({ state: 'visible', timeout: 15000 });
  const z = (loc) => loc.evaluate((el) => {
    let n = el;
    while (n && n !== document.body) {
      const s = getComputedStyle(n);
      if (s.position !== 'static' && s.zIndex !== 'auto') return parseInt(s.zIndex, 10);
      n = n.parentElement;
    }
    return 0;
  });
  const banner = await z(page.locator('[data-rm-view="banner"]'));
  const pop = await z(popup);
  assert.ok(banner > pop, 'banner z ' + banner + ' > popup z ' + pop);
  const topEl = await page.evaluate(() => {
    const r = document.querySelector('[data-rm-action="accept"]').getBoundingClientRect();
    return document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2).closest('#rm-cc') !== null;
  });
  assert.ok(topEl, 'accept button is clickable above the popup');
  await context.close();
});

test('global colors option picks kit primary color', async () => {
  setSettings({ blocking: { enabled_services: ['youtube'] }, design: { use_elementor_globals: true } });
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/?page_id=' + pageId);
  const bg = await page.locator('[data-rm-action="accept"]').evaluate((el) => getComputedStyle(el).backgroundColor);
  assert.strictEqual(bg, 'rgb(192, 57, 43)');
  await context.close();
  setSettings({ blocking: { enabled_services: ['youtube'] } });
  const p2 = await newPage(browser);
  await p2.page.goto(BASE + '/?page_id=' + pageId);
  const bg2 = await p2.page.locator('[data-rm-action="accept"]').evaluate((el) => getComputedStyle(el).backgroundColor);
  assert.notStrictEqual(bg2, 'rgb(192, 57, 43)', 'option off: own color');
  await p2.context.close();
});
