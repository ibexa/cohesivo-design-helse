import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const scss = path.resolve(here, '../../src/bundle/Resources/public/scss');
const read = (file) => readFileSync(path.join(scss, file), 'utf8');

// Declarations only: Sass variables, comments and media queries may keep a literal (a breakpoint is not a token).
const declarations = (file) => read(file)
    .split('\n')
    .filter((line) => !/^\s*(\/\/|\$|@media)/.test(line));

test('the ghost button hover uses a token the dark theme remaps, not a raw brand step', () => {
    const source = read('components/_button.scss');
    const hover = source.match(/\.btn--ghost\s*\{[\s\S]*?&:hover\s*\{([^}]*)\}/);

    assert.ok(hover, '.btn--ghost:hover not found');
    assert.match(hover[1], /background-color:\s*var\(--surface-highlight\)/);
    assert.doesNotMatch(hover[1], /--brand-\d+/);
    assert.match(read('tokens/_dark.scss'), /surface-highlight:/, 'the dark layer remaps it');
});

for (const file of ['base/_motion.scss', 'components/_fallback.scss', 'components/_header.scss', 'base/_prose.scss']) {
    test(`${file} holds no raw colour function`, () => {
        assert.deepEqual(declarations(file).filter((line) => /\brgba?\(|\bhsla?\(|#[0-9a-f]{3,8}\b/i.test(line)), []);
    });
}

for (const file of ['base/_motion.scss', 'components/_fallback.scss', 'components/_header.scss']) {
    test(`${file} holds no raw rem length`, () => {
        assert.deepEqual(declarations(file).filter((line) => /\d(\.\d+)?rem\b/.test(line)), []);
    });
}

test('base/_prose.scss uses em only where the length scales with the font', () => {
    const allowed = /^\s*(margin(-top|-bottom)?|padding(-left|-right)?|left|top|width|height|font-size|letter-spacing|line-height):/;
    const offenders = declarations('base/_prose.scss').filter((line) => /\d(\.\d+)?em\b/.test(line) && !allowed.test(line));

    assert.deepEqual(offenders, []);
    assert.deepEqual(declarations('base/_prose.scss').filter((line) => /\d(\.\d+)?rem\b/.test(line)), []);
});

test('the form-level error (the login error) is foreground text on the danger fill, not danger-500 (4.3:1 in light)', () => {
    const rule = read('components/_form.scss').match(/\.helse-form__error--form\s*\{([^}]*)\}/);

    assert.ok(rule, '.helse-form__error--form not found');
    assert.match(rule[1], /color:\s*var\(--foreground\)/);
    assert.match(rule[1], /background-color:\s*var\(--danger-100\)/);
});

// The move notice's dismiss button (helse_commerce layout/_saved_list_move) is `hidden` while the card is closed, but
// `.notice__close` sets `display: flex`; only an `!important` [hidden] rule keeps it out of the tab order and the
// accessibility tree (the closed card is clipped, not display: none, so its live region is still announced).
test('the [hidden] reset is !important, so a hidden notice close button stays hidden', () => {
    assert.match(read('base/_reset.scss'), /\[hidden\][^{]*\{\s*display:\s*none\s*!important;\s*\}/);
    assert.match(read('components/_notice.scss'), /\.notice__close\s*\{[^}]*display:\s*flex/, 'the rule it has to beat');
    const card = read('components/_saved-list.scss').match(/\.saved-list-move__card\s*\{([\s\S]*?)\n\}/);

    assert.ok(card, '.saved-list-move__card not found');
    assert.match(card[1], /&:not\(\[data-open\]\)\s*\{[^}]*clip-path:\s*inset\(50%\)/);
    assert.doesNotMatch(card[1], /display:\s*none/, 'the closed card keeps its live region in the accessibility tree');
});
