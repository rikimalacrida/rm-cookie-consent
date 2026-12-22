'use strict';
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const { BASE, setSettings, newPage, axe, SHOTS } = require('./helpers');

let browser;
test.before(async () => {
  fs.mkdirSync(SHOTS, { recursive: true });
  browser = await chromium.launch();
});
test.after(async () => {
  await browser.close();
  setSettings({});
});

async function openBanner(layout, viewport, extra) {
  setSettings(Object.assign({ layout, blocking: { enabled_services: ['ga4', 'youtube'] } }, extra || {}));
  const { context, page } = await newPage(browser, viewport ? { viewport } : {});
  await page.goto(BASE + '/', { waitUntil: 'load' });
  await page.waitForSelector('[data-rm-view="banner"]:not([hidden])');
  return { context, page };
}

test('box layout bottom-left within viewport at 1280x800 and 390x844', async () => {
  for (const vp of [{ width: 1280, height: 800 }, { width: 390, height: 844 }]) {
    const { context, page } = await openBanner('box', vp);
    const box = await page.locator('[data-rm-view="banner"]').boundingBox();
    assert.ok(box.x >= 0 && box.x <= 32, 'left edge ' + box.x);
    assert.ok(box.y + box.height <= vp.height && vp.height - (box.y + box.height) <= 32, 'bottom ' + (box.y + box.height));
    assert.ok(box.x + box.width <= vp.width, 'fits horizontally');
    if (vp.width === 1280) {
      assert.ok(Math.abs(box.width - 440) <= 1, 'width ' + box.width);
    } else {
      assert.ok(Math.abs(box.width - (vp.width - 32)) <= 1, 'mobile width ' + box.width);
    }
    await page.screenshot({ path: path.join(SHOTS, 'box-' + vp.width + '.png') });
    await context.close();
  }
});

test('box bottom-right position', async () => {
  const { context, page } = await openBanner('box', null, { position: 'bottom-right' });
  const box = await page.locator('[data-rm-view="banner"]').boundingBox();
  assert.ok(1280 - (box.x + box.width) <= 32 && 1280 - (box.x + box.width) >= 0);
  await context.close();
});

test('bar spans full width', async () => {
  const { context, page } = await openBanner('bar');
  const box = await page.locator('[data-rm-view="banner"]').boundingBox();
  assert.strictEqual(Math.round(box.x), 0);
  assert.ok(Math.abs(box.width - 1280) <= 1, 'width ' + box.width);
  assert.ok(Math.abs(box.y + box.height - 800) <= 1, 'at the bottom');
  assert.ok(box.height < 200, 'bar stays compact on desktop: ' + box.height);
  await page.screenshot({ path: path.join(SHOTS, 'bar-1280.png') });
  await context.close();
});

test('modal centers and dims page', async () => {
  const { context, page } = await openBanner('modal');
  const box = await page.locator('[data-rm-view="banner"]').boundingBox();
  assert.ok(Math.abs(box.x + box.width / 2 - 640) <= 2, 'horizontal center');
  assert.ok(Math.abs(box.y + box.height / 2 - 400) <= 2, 'vertical center');
  assert.ok(Math.abs(box.width - 340) <= 1, 'width ' + box.width);
  const overlay = page.locator('[data-rm-view="overlay"]');
  assert.ok(await overlay.isVisible());
  const ob = await overlay.boundingBox();
  assert.deepStrictEqual([ob.x, ob.y, ob.width, ob.height].map(Math.round), [0, 0, 1280, 800]);
  assert.strictEqual(await overlay.evaluate((el) => getComputedStyle(el).backgroundColor), 'rgba(20, 26, 36, 0.55)');
  await page.screenshot({ path: path.join(SHOTS, 'modal-1280.png') });
  await context.close();
});

test('accept and reject have identical computed styles', async () => {
  for (const layout of ['box', 'bar', 'modal']) {
    const { context, page } = await openBanner(layout);
    const props = ['backgroundColor', 'color', 'fontWeight', 'fontSize', 'paddingTop', 'paddingLeft', 'borderTopWidth', 'borderTopColor', 'borderRadius', 'height'];
    const style = (action) => page.locator('[data-rm-action="' + action + '"]').evaluate((el, p) => {
      const cs = getComputedStyle(el);
      const out = {};
      p.forEach((k) => { out[k] = cs[k]; });
      return out;
    }, props);
    assert.deepStrictEqual(await style('accept'), await style('reject'), layout);
    const h = await page.locator('[data-rm-action="accept"]').boundingBox();
    assert.ok(h.height >= 44, 'target at least 44px tall: ' + h.height);
    await context.close();
  }
});

test('axe: no violations in banner and preferences', async () => {
  const { context, page } = await openBanner('box');
  assert.deepStrictEqual(await axe(page, '#rm-cc'), [], 'banner');
  await page.click('[data-rm-action="customize"]');
  await page.waitForSelector('[data-rm-view="prefs"]:not([hidden])');
  assert.deepStrictEqual(await axe(page, '#rm-cc'), [], 'preferences');
  await page.screenshot({ path: path.join(SHOTS, 'preferences-1280.png') });
  await context.close();
});

test('preferences dialog size and switches', async () => {
  const { context, page } = await openBanner('box');
  await page.click('[data-rm-action="customize"]');
  const dlg = await page.locator('[data-rm-view="prefs"]').boundingBox();
  assert.ok(Math.abs(dlg.width - 580) <= 1, 'width ' + dlg.width);
  assert.ok(dlg.y >= 0 && dlg.y + dlg.height <= 800, 'fits vertically');
  const sw = await page.locator('[data-rm-switch="statistics"]').boundingBox();
  assert.deepStrictEqual([Math.round(sw.width), Math.round(sw.height)], [46, 26]);
  await context.close();
});

test('focus visible on all buttons', async () => {
  const { context, page } = await openBanner('box');
  const seen = new Set();
  for (let i = 0; i < 40 && seen.size < 4; i++) {
    await page.keyboard.press('Tab');
    const info = await page.evaluate(() => {
      const el = document.activeElement;
      if (!el || !el.closest('#rm-cc')) return null;
      const cs = getComputedStyle(el);
      return { id: el.getAttribute('data-rm-action'), outline: cs.outlineStyle, width: parseFloat(cs.outlineWidth) };
    });
    if (info && info.id) {
      seen.add(info.id);
      assert.notStrictEqual(info.outline, 'none', info.id);
      assert.ok(info.width >= 2, info.id + ' outline ' + info.width);
    }
  }
  assert.deepStrictEqual([...seen].sort(), ['accept', 'close', 'customize', 'reject']);
  await context.close();
});

test('prefers-reduced-motion disables transitions', async () => {
  setSettings({ layout: 'box', blocking: { enabled_services: ['ga4'] } });
  const { context, page } = await newPage(browser, { reducedMotion: 'reduce' });
  await page.goto(BASE + '/');
  await page.waitForSelector('[data-rm-view="banner"]:not([hidden])');
  const d = await page.evaluate(() => [...document.querySelectorAll('#rm-cc, #rm-cc *')].map((el) => getComputedStyle(el).transitionDuration).filter((t) => t.split(',').some((x) => parseFloat(x) > 0)));
  assert.deepStrictEqual(d, []);
  await context.close();
  const normal = await newPage(browser);
  await normal.page.goto(BASE + '/');
  await normal.page.waitForSelector('[data-rm-view="banner"]:not([hidden])');
  const t = await normal.page.locator('[data-rm-view="banner"]').evaluate((el) => getComputedStyle(el).transitionDuration);
  assert.notStrictEqual(t, '0s', 'normal motion keeps a transition');
  await normal.context.close();
});
