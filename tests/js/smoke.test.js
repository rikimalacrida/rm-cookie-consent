const test = require('node:test');
const assert = require('node:assert');
const { JSDOM } = require('jsdom');

test('jsdom provides a document', () => {
  const dom = new JSDOM('<!doctype html><p>ok</p>');
  assert.ok(dom.window.document);
  assert.strictEqual(dom.window.document.querySelector('p').textContent, 'ok');
});
