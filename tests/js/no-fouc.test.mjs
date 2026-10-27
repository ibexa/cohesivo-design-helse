import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { JSDOM } from 'jsdom';

// The inline head script of layout/_no_fouc_script.html.twig, run as the browser would: before the stylesheet,
// against an <html> that already carries the design variant's attributes.
const partial = fs.readFileSync(new URL('../../src/bundle/Resources/views/themes/helse/layout/_no_fouc_script.html.twig', import.meta.url), 'utf8');
const source = partial.replace(/\{#[\s\S]*?#\}/g, '').match(/<script>([\s\S]*?)<\/script>/)[1];

const run = ({ htmlAttributes = '', stored = null, storageThrows = false } = {}) => {
    const dom = new JSDOM(`<!doctype html><html${htmlAttributes}><head></head><body></body></html>`, {
        url: 'https://shop.test/sf-dark/',
        runScripts: 'outside-only',
    });
    const win = dom.window;

    if (storageThrows) {
        const boom = () => { throw new Error('blocked'); };
        Object.defineProperty(win, 'localStorage', { value: { getItem: boom, setItem: boom } });
    } else if (stored !== null) {
        win.localStorage.setItem('helse-theme', stored);
    }
    win.eval(source);

    return win.document.documentElement.getAttribute('data-theme');
};

const DARK_DESIGN = ' data-helse-variant="dark" data-default-theme="dark"';

test('a stored light choice wins over the design default', () => {
    assert.equal(run({ htmlAttributes: DARK_DESIGN, stored: 'light' }), 'light');
});

test('a stored dark choice is applied', () => {
    assert.equal(run({ stored: 'dark' }), 'dark');
});

test('with nothing stored the design default is applied', () => {
    assert.equal(run({ htmlAttributes: DARK_DESIGN }), 'dark');
});

test('with nothing stored and no design default nothing is set (the OS decides)', () => {
    assert.equal(run(), null);
});

test('an unknown stored value is ignored in favour of the design default', () => {
    assert.equal(run({ htmlAttributes: DARK_DESIGN, stored: 'sepia' }), 'dark');
});

test('an unknown design default is ignored', () => {
    assert.equal(run({ htmlAttributes: ' data-default-theme="sepia"' }), null);
});

test('blocked storage still applies the design default', () => {
    assert.equal(run({ htmlAttributes: DARK_DESIGN, storageThrows: true }), 'dark');
});
