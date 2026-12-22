'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { chromium } = require('playwright');
const { BASE, wp, setSettings, newPage } = require('./helpers');

let browser;
let videoPost;

test.before(async () => {
  browser = await chromium.launch();
  setSettings({ blocking: { enabled_services: ['ga4'] } });
  videoPost = wp(['post', 'create', '--user=admin', '--post_status=publish', '--post_title=Video', '--post_content=<iframe width="560" height="315" src="https://www.youtube.com/embed/aqz-KE-bpKQ" title="Video"></iframe>', '--porcelain']).trim();
});

test.after(async () => {
  await browser.close();
  wp(['post', 'delete', videoPost, '--force']);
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

async function visitor() {
  return newPage(browser);
}

async function save(page) {
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  assert.ok(await page.locator('#setting-error-settings_updated, .notice-success').count() > 0, 'saved notice');
}

test('change layout to bar and see it on front', async () => {
  const a = await admin();
  await a.page.goto(BASE + '/wp-admin/admin.php?page=rm-cc&tab=banner');
  await a.page.selectOption('#rm-cc-layout', 'bar');
  await a.page.fill('#rm-cc-texts-banner-title', 'Titolo di prova');
  await save(a.page);
  assert.strictEqual(await a.page.inputValue('#rm-cc-layout'), 'bar');
  await a.context.close();
  const v = await visitor();
  await v.page.goto(BASE + '/');
  await v.page.waitForSelector('[data-rm-view="banner"]:not([hidden])');
  assert.strictEqual(await v.page.locator('#rm-cc').getAttribute('class'), 'rm-cc rm-cc--bar rm-cc--bottom-left rm-cc-open');
  assert.strictEqual(await v.page.locator('#rm-cc-banner-title').textContent(), 'Titolo di prova');
  await v.context.close();
});

test('unchecking a checkbox saves false', async () => {
  const a = await admin();
  await a.page.goto(BASE + '/wp-admin/admin.php?page=rm-cc&tab=banner');
  await a.page.uncheck('#rm-cc-show-close');
  await save(a.page);
  assert.strictEqual(await a.page.isChecked('#rm-cc-show-close'), false);
  await a.page.check('#rm-cc-show-close');
  await save(a.page);
  await a.context.close();
});

test('enable YouTube and see placeholder', async () => {
  const a = await admin();
  await a.page.goto(BASE + '/wp-admin/admin.php?page=rm-cc&tab=services');
  await a.page.check('#rm-cc-svc-youtube');
  await save(a.page);
  assert.ok(await a.page.isChecked('#rm-cc-svc-youtube'));
  assert.ok(await a.page.isChecked('#rm-cc-svc-ga4'), 'other services kept');
  await a.context.close();
  const v = await visitor();
  await v.page.goto(BASE + '/?p=' + videoPost);
  const ph = v.page.locator('.rm-cc-placeholder');
  await ph.waitFor();
  assert.match(await ph.textContent(), /YouTube/);
  assert.strictEqual(await v.page.locator('iframe[src*="youtube"]').count(), 0, 'no youtube request before consent');
  await v.page.click('.rm-cc-placeholder button');
  await v.page.waitForSelector('iframe[src*="youtube.com/embed"]', { state: 'attached' });
  await v.context.close();
});

test('add custom service and see blocked script on front', async () => {
  const a = await admin();
  await a.page.goto(BASE + '/wp-admin/admin.php?page=rm-cc&tab=scripts');
  await a.page.click('[data-rm-add="services"]');
  const box = a.page.locator('.rm-cc-service-box').last();
  await box.locator('input[name$="[name]"]').fill('Test tracker');
  await box.locator('select').selectOption('statistics');
  await box.locator('textarea[name$="[head]"]').fill('<script>window.rmCustomRan = true;</script>');
  await box.locator('textarea[name$="[cookies_text]"]').fill('_tt | 1 year | Test');
  await save(a.page);
  assert.strictEqual(await a.page.locator('.rm-cc-repeater .rm-cc-service-box textarea[name$="[head]"]').first().inputValue(), '<script>window.rmCustomRan = true;</script>');
  await a.context.close();
  const v = await visitor();
  await v.page.goto(BASE + '/');
  const blocked = v.page.locator('script[type="text/plain"][data-rm-service^="custom-"]');
  assert.strictEqual(await blocked.count(), 1);
  assert.strictEqual(await v.page.evaluate(() => window.rmCustomRan), undefined);
  await v.page.click('[data-rm-action="customize"]');
  await v.page.click('[data-rm-switch="statistics"]');
  await v.page.click('[data-rm-action="save"]');
  assert.strictEqual(await v.page.evaluate(() => window.rmCustomRan), true);
  await v.context.close();
});

test('force reconsent shows banner again for returning visitor', async () => {
  const v = await visitor();
  await v.page.goto(BASE + '/');
  await v.page.click('[data-rm-action="accept"]');
  await v.page.reload();
  assert.ok(await v.page.locator('[data-rm-view="banner"]').isHidden());
  const a = await admin();
  await a.page.goto(BASE + '/wp-admin/admin.php?page=rm-cc&tab=advanced');
  await Promise.all([a.page.waitForNavigation(), a.page.click('#rm-cc-reconsent')]);
  assert.ok(await a.page.locator('.notice-success').count() > 0);
  await a.context.close();
  await v.page.reload();
  await v.page.waitForSelector('[data-rm-view="banner"]:not([hidden])');
  await v.context.close();
});

test('settings export downloads JSON', async () => {
  const a = await admin();
  await a.page.goto(BASE + '/wp-admin/admin.php?page=rm-cc&tab=tools');
  const [download] = await Promise.all([a.page.waitForEvent('download'), a.page.click('text=Download settings')]);
  assert.match(download.suggestedFilename(), /^rm-cookie-consent-settings-\d{4}-\d{2}-\d{2}\.json$/);
  await a.context.close();
});

test('consent log lists a visitor choice and exports CSV', async () => {
  const v = await visitor();
  await v.page.goto(BASE + '/');
  await v.page.click('[data-rm-action="reject"]');
  const id = await v.page.evaluate(() => window.rmConsent.get().id);
  await v.page.waitForTimeout(500);
  await v.context.close();
  const a = await admin();
  await a.page.goto(BASE + '/wp-admin/admin.php?page=rm-cc-log&s=' + id);
  assert.strictEqual(await a.page.locator('table.wp-list-table tbody tr').count(), 1);
  assert.match(await a.page.locator('table.wp-list-table tbody').textContent(), new RegExp(id));
  const [download] = await Promise.all([a.page.waitForEvent('download'), a.page.click('text=Download CSV')]);
  assert.match(download.suggestedFilename(), /^registro-consensi-.*\.csv$/);
  const csv = require('node:fs').readFileSync(await download.path(), 'utf8');
  assert.match(csv, new RegExp(id));
  await a.context.close();
});
