import { test } from 'node:test';
import assert from 'node:assert/strict';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import * as sass from 'sass';

const here = path.dirname(fileURLToPath(import.meta.url));
const components = path.resolve(here, '../../src/bundle/Resources/public/scss/components');
const css = (file) => sass.compile(path.join(components, file)).css;

// A discounted line prints four prices and a badge. Unbounded, that column takes the width of the name, which then
// breaks after every letter.
test('from 40rem the figures of a cart line are capped, so a discount wraps instead of squeezing the name', () => {
    const wide = [...css('_cart.scss').matchAll(/@media \(width >= 40rem\) \{\s*\.cart-line__figures \{([^}]*)\}/g)]
        .map((match) => match[1])
        .join('');

    assert.match(wide, /max-width:\s*15\.5rem/);
    assert.match(css('_cart.scss'), /\.cart-line__subtotal-prices \{[^}]*flex-wrap:\s*wrap/);
});

test('the subtotal of a cart line stays at the end when a discount wraps it', () => {
    assert.match(css('_cart.scss'), /\.cart-line__subtotal \{[^}]*margin:\s*0 0 0 auto/);
});
