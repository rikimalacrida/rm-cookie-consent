'use strict';
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const fs = require('node:fs');
const os = require('node:os');
const { execFileSync } = require('node:child_process');

const ROOT = path.join(__dirname, '..', '..');

test('release zip has production files only', { timeout: 300000 }, () => {
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'rmzip-'));
  try {
    execFileSync(path.join(ROOT, 'bin', 'build-zip.sh'), [out], { stdio: 'pipe' });
    const list = execFileSync('unzip', ['-Z1', path.join(out, 'rm-cookie-consent.zip')], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 }).split('\n');
    const has = (p) => list.some((f) => f.startsWith(p));
    assert.ok(has('rm-cookie-consent/rm-cookie-consent.php'));
    assert.ok(has('rm-cookie-consent/uninstall.php'));
    assert.ok(has('rm-cookie-consent/vendor/yahnis-elsts/plugin-update-checker/'));
    assert.ok(has('rm-cookie-consent/vendor/autoload.php'));
    assert.ok(has('rm-cookie-consent/assets/dist/consent.js'));
    assert.ok(has('rm-cookie-consent/assets/dist/consent.css'));
    assert.ok(has('rm-cookie-consent/assets/js/head.js'), 'head.js is printed inline from the source file');
    assert.ok(has('rm-cookie-consent/languages/rm-cookie-consent-it_IT.mo'));
    assert.ok(has('rm-cookie-consent/wpml-config.xml'));
    for (const bad of ['rm-cookie-consent/tests/', 'rm-cookie-consent/node_modules/', 'rm-cookie-consent/.github/', 'rm-cookie-consent/composer.json', 'rm-cookie-consent/vendor/phpunit/', 'rm-cookie-consent/vendor/wp-phpunit/', 'rm-cookie-consent/bin/', 'rm-cookie-consent/.superpowers/']) {
      assert.ok(!has(bad), 'zip must not contain ' + bad);
    }
    assert.ok(!list.some((f) => /elementor-pro/i.test(f)), 'no Elementor Pro files');
    assert.ok(list.every((f) => f === '' || f.startsWith('rm-cookie-consent/')), 'single root folder');
  } finally {
    fs.rmSync(out, { recursive: true, force: true });
  }
});
