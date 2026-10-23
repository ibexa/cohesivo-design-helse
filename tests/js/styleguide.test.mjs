import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init, render } from '../../src/bundle/Resources/public/js/modules/styleguide.js';
import { makeDom } from './helpers/dom.mjs';

const TOKEN = (name, kind) => `<div data-helse="styleguide-token" data-token="${name}" data-kind="${kind}">
    <span class="styleguide-token__sample"></span><code data-helse-value></code></div>`;

// jsdom does not resolve custom properties from stylesheets, so getComputedStyle is stubbed with a fixed table.
const stubStyles = (win, properties, background = 'rgb(1, 2, 3)') => {
    win.getComputedStyle = (element) => ({
        getPropertyValue: (name) => (element === win.document.documentElement ? properties[name] ?? '' : ''),
        backgroundColor: background,
    });
};

test('a hex colour is shown as declared', () => {
    const win = makeDom(TOKEN('--brand-500', 'color'));
    stubStyles(win, { '--brand-500': ' #1c75bc ' });

    render(win.document);

    assert.equal(win.document.querySelector('[data-helse-value]').textContent, '#1c75bc');
});

test('a colour that is not a hex falls back to the painted background', () => {
    const win = makeDom(TOKEN('--brand-100', 'color'));
    stubStyles(win, { '--brand-100': 'color-mix(in oklch, red 10%, white)' });

    render(win.document);

    assert.equal(win.document.querySelector('[data-helse-value]').textContent, 'rgb(1, 2, 3)');
});

test('non-colour tokens show their raw value', () => {
    const win = makeDom(TOKEN('--radius-md', 'value'));
    stubStyles(win, { '--radius-md': '0.75rem' });

    render(win.document);

    assert.equal(win.document.querySelector('[data-helse-value]').textContent, '0.75rem');
});

test('init refreshes the values when data-theme changes', async () => {
    const win = makeDom(TOKEN('--background', 'color'));
    let current = '#f6f8fb';
    win.getComputedStyle = (element) => ({
        getPropertyValue: () => (element === win.document.documentElement ? current : ''),
        backgroundColor: '',
    });
    init(win.document);
    assert.equal(win.document.querySelector('[data-helse-value]').textContent, '#f6f8fb');

    current = '#081a2b';
    win.document.documentElement.setAttribute('data-theme', 'dark');
    await new Promise((resolve) => win.setTimeout(resolve, 0));

    assert.equal(win.document.querySelector('[data-helse-value]').textContent, '#081a2b');
});

test('init is a no-op on pages without tokens', () => {
    const win = makeDom('<p>none</p>');

    assert.doesNotThrow(() => init(win.document));
});
