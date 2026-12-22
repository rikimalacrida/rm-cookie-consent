'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { chromium } = require('playwright');
const { BASE, wp, setSettings, newPage } = require('./helpers');

let browser;
let post;

test.before(async () => {
  browser = await chromium.launch();
  setSettings({});
  wp(['option', 'delete', 'rm_cc_detected']);
  wp(['option', 'delete', 'rm_cc_scan_report']);
  const content =
    '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto">' +
    '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST"></script>' +
    '<script>document.cookie = "foo_track=1; path=/";</script><p>Pagina di prova</p>';
  post = wp(['post', 'create', '--user=admin', '--post_type=page', '--post_status=publish', '--post_title=Analisi prova', '--post_content=' + content, '--porcelain']).trim();
});

test.after(async () => {
  await browser.close();
  wp(['post', 'delete', post, '--force']);
  wp(['option', 'delete', 'rm_cc_detected']);
  wp(['option', 'delete', 'rm_cc_scan_report']);
  setSettings({});
});

test('site analysis finds the services and the unknown cookie of a page', { timeout: 120000 }, async () => {
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  await page.goto(BASE + '/wp-admin/admin.php?page=rm-cc-scan');
  const url = wp(['post', 'url', post]).trim();
  await page.locator('input[name="rm_cc_scan_page"]').evaluateAll((els) => els.forEach((el) => { el.checked = false; }));
  await page.fill('#rm-cc-scan-extra', url);
  await Promise.all([
    page.waitForNavigation({ timeout: 90000 }),
    page.click('#rm-cc-scan-start')
  ]);
  const report = await page.locator('.rm-cc-scan-report').innerText();
  assert.match(report, /Google Analytics 4/);
  assert.match(report, /Google Fonts/);
  assert.match(report, /foo_track/);
  assert.ok(await page.locator('.rm-cc-verdict-warn').count(), 'warning verdict');
  const detected = wp(['option', 'get', 'rm_cc_detected', '--format=json']);
  assert.match(detected, /ga4/);
  assert.match(detected, /google_fonts/);
  // The analysis stores no consent and no log entry for the administrator.
  const cookies = await context.cookies();
  assert.ok(!cookies.some((c) => c.name === 'rm_consent'), 'no consent cookie');
  await context.close();
});
