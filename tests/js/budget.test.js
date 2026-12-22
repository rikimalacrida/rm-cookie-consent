'use strict';
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const zlib = require('node:zlib');
const esbuild = require('esbuild');

const ROOT = path.join(__dirname, '..', '..');

function minified(file, loader) {
  const out = esbuild.buildSync({ entryPoints: [path.join(ROOT, file)], bundle: false, minify: true, write: false, loader: { ['.' + loader]: loader } });
  return Buffer.from(out.outputFiles[0].contents);
}

test('visitor assets stay under 15 KB gzipped', () => {
  const js = zlib.gzipSync(minified('assets/js/consent.js', 'js'), { level: 9 }).length;
  const css = zlib.gzipSync(minified('assets/css/consent.css', 'css'), { level: 9 }).length;
  assert.ok(css > 500, 'stylesheet is not empty (' + css + ' bytes)');
  assert.ok(js + css < 15360, 'js ' + js + ' + css ' + css + ' bytes');
});
