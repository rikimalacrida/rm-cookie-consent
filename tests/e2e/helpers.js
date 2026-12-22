'use strict';
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const BASE = process.env.RM_E2E_URL || 'http://localhost:8889';
const WP_CLI = process.env.RM_WP_CLI || '/home/user/wp-env/wp-cli.phar';
const WP_PATH = process.env.RM_WP_PATH || '/home/user/wp-env/wordpress';
const AXE = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const SHOTS = path.join(__dirname, '__screenshots__');

function wp(args) {
  return execFileSync('php', [WP_CLI, '--path=' + WP_PATH, '--allow-root', '--skip-themes'].concat(args), { encoding: 'utf8' });
}

function php(code) {
  return wp(['eval', code]);
}

/** Reset plugin settings to defaults plus a patch (deep-merged). */
function setSettings(patch) {
  const b64 = Buffer.from(JSON.stringify(patch || {})).toString('base64');
  php("$p = json_decode( base64_decode( '" + b64 + "' ), true ); update_option( 'rm_cc_settings', \\RM\\CookieConsent\\Settings::merge( \\RM\\CookieConsent\\Settings::defaults(), $p ) );");
}

async function newPage(browser, opts) {
  const context = await browser.newContext(Object.assign({ viewport: { width: 1280, height: 800 } }, opts || {}));
  const page = await context.newPage();
  return { context, page };
}

async function axe(page, selector) {
  await page.addScriptTag({ content: AXE });
  return page.evaluate(async (sel) => {
    const r = await window.axe.run(sel, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'] } });
    return r.violations.map((v) => v.id + ': ' + v.nodes.map((n) => n.target.join(' ')).join(', '));
  }, selector);
}

module.exports = { BASE, wp, php, setSettings, newPage, axe, SHOTS };
