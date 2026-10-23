import { test } from 'node:test';
import assert from 'node:assert/strict';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import * as sass from 'sass';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const entry = path.join(root, 'src/bundle/Resources/public/scss/helse.scss');

// Mirrors the webpack alias registered in ibexa.config.js: the generator file is swapped per fixture.
const compileWith = (fixture) => sass.compile(entry, {
    style: 'expanded',
    silenceDeprecations: ['import'],
    importers: [{
        findFileUrl(url) {
            return url === '~helse-generator-variables'
                ? pathToFileURL(path.join(here, 'fixtures', `${fixture}.scss`))
                : null;
        },
    }],
}).css;

const css = {
    helse: compileWith('helse'),
    teal: compileWith('teal'),
    empty: compileWith('empty'),
};

// Sass drops the optional quotes around attribute values; `[data-theme=dark]` is the same selector.
const DARK_MEDIA = /@media \(prefers-color-scheme: dark\)\s*\{\s*:root:not\(\[data-theme="?light"?\]\)\s*\{/;
const DARK_ATTR = /:root\[data-theme="?dark"?\]\s*\{/;

const block = (output, selectorRegex) => {
    const match = output.match(selectorRegex);
    assert.ok(match, `block ${selectorRegex} not found`);
    const start = match.index + match[0].length;

    return output.slice(start, output.indexOf('}', start));
};

test('helse generator values emit the hand-tuned scales verbatim', () => {
    assert.match(css.helse, /--brand-500: #1c75bc;/);
    assert.match(css.helse, /--brand-50: #eff6fc;/);
    assert.match(css.helse, /--brand-900: #112f4b;/);
    assert.match(css.helse, /--accent-500: #00aeef;/);
    assert.match(css.helse, /--accent-700: #0a7099;/);
    assert.match(css.helse, /--ink-900: #101828;/);
    assert.match(css.helse, /--ink-500: #667085;/);
    assert.doesNotMatch(css.helse, /color-mix\(/);
});

test('missing generator file yields exactly the helse output', () => {
    assert.equal(css.empty, css.helse);
});

test('a non-helse primary derives the brand scale with color-mix', () => {
    assert.match(css.teal, /--brand-500: #288790;/);
    assert.match(css.teal, /--brand-50: color-mix\(in oklch, var\(--brand-500\) \d+%, white\);/);
    assert.match(css.teal, /--brand-900: color-mix\(in oklch, var\(--brand-500\) \d+%, black\);/);
});

test('teal generator maps accent, links and foreground', () => {
    assert.match(css.teal, /--accent-500: #f15a10;/);
    assert.match(css.teal, /--accent-100: color-mix\(in oklch, var\(--accent-500\)/);
    assert.match(css.teal, /--link: #333333;/);
    assert.match(css.teal, /--link-hover: #ff0000;/);
    assert.match(css.teal, /--ink-900: #000000;/);
    assert.match(css.teal, /--foreground: var\(--ink-900\);/);
});

test('both dark blocks exist in every output', () => {
    for (const [name, output] of Object.entries(css)) {
        assert.match(output, DARK_MEDIA, `${name}: prefers-color-scheme block`);
        assert.match(output, DARK_ATTR, `${name}: data-theme block`);
    }
});

test('helse dark overrides are the headless values, identical in both blocks', () => {
    const media = block(css.helse, DARK_MEDIA);
    const attr = block(css.helse, DARK_ATTR);

    assert.match(attr, /--background: #081a2b;/);
    assert.match(attr, /--surface: #102a41;/);
    assert.match(attr, /--primary: var\(--brand-300\);/);
    assert.match(attr, /--accent-on-tint: var\(--accent-300\);/);
    assert.match(attr, /--logo-cyan: #38c6ff;/);
    assert.equal(media.replace(/\s+/g, ' ').split(';').sort().join(';'), attr.replace(/\s+/g, ' ').split(';').sort().join(';'));
});

test('non-helse dark overrides derive from the scales', () => {
    const attr = block(css.teal, DARK_ATTR);

    assert.match(attr, /--primary: var\(--brand-300\);/);
    assert.match(attr, /--primary-hover: var\(--brand-200\);/);
    assert.match(attr, /--accent-on-tint: var\(--accent-300\);/);
    assert.match(attr, /--background: color-mix\(in oklch, var\(--brand-900\)/);
    assert.doesNotMatch(attr, /#081a2b/);
});

test('accent is never small text: on-tint uses the 700 step in light mode', () => {
    for (const output of [css.helse, css.teal]) {
        assert.match(output, /--accent-on-tint: var\(--accent-700\);/);
    }
});

test('every interface token is defined', () => {
    const names = [
        ...[50, 100, 200, 300, 400, 500, 600, 700, 800, 900].map((s) => `brand-${s}`),
        ...[100, 200, 300, 400, 500, 600, 700].map((s) => `accent-${s}`),
        ...[200, 300, 400, 500, 700, 800, 900].map((s) => `ink-${s}`),
        'logo-cyan', 'logo-blue', 'logo-wordmark',
        'background', 'foreground', 'surface', 'surface-muted', 'surface-dark', 'on-dark',
        'muted-foreground', 'border', 'border-strong', 'primary', 'primary-hover', 'primary-foreground',
        'accent', 'ring', 'success-500', 'success-100', 'danger-500', 'danger-100', 'quote-foreground',
        'surface-highlight', 'accent-on-tint', 'brand-on-tint', 'ink-on-tint', 'link', 'link-hover',
        ...['display', 'h1', 'h2', 'h3', 'lead', 'body', 'small', 'eyebrow'].flatMap((t) => [`text-${t}`, `leading-${t}`]),
        'tracking-display', 'tracking-h1', 'tracking-h2', 'tracking-eyebrow',
        'radius-xs', 'radius-sm', 'radius-md', 'radius-lg', 'radius-xl', 'radius-2xl', 'radius-full',
        'shadow-sm', 'shadow-md', 'shadow-lg', 'shadow-glow',
        'font-sans', 'font-serif',
    ];

    for (const name of names) {
        for (const [fixture, output] of Object.entries(css)) {
            assert.match(output, new RegExp(`--${name}: `), `${fixture}: --${name}`);
        }
    }
});

test('headless type scale is copied verbatim', () => {
    assert.match(css.helse, /--text-display: clamp\(2\.75rem, 1\.35rem \+ 6vw, 5\.25rem\);/);
    assert.match(css.helse, /--leading-display: 1\.02;/);
    assert.match(css.helse, /--tracking-eyebrow: 0\.16em;/);
    assert.match(css.helse, /--shadow-glow: 0 0 0 1px rgba\(28, 117, 188, 0\.12\), 0 18px 44px -20px rgba\(28, 117, 188, 0\.45\);/);
});

test('base classes and fonts are emitted', () => {
    for (const selector of ['.btn', '.btn--primary', '.btn--secondary', '.btn--ghost', '.btn--sm', '.btn--md', '.btn--lg',
        '.prose', '.prose.prose-lead', '.prose.prose-dropcap', '.grid-12', '.container', '.reveal', '.page-transition',
        '.sr-only', '.skeleton-shimmer']) {
        assert.ok(css.helse.includes(`${selector} `) || css.helse.includes(`${selector},`), selector);
    }
    assert.match(css.helse, /font-family: "Hanken Grotesk";/);
    assert.match(css.helse, /font-family: "Fraunces";/);
    assert.match(css.helse, /font-display: swap;/);
});

test('stylelint passes on the package scss', () => {
    execFileSync(path.join(root, 'node_modules/.bin/stylelint'), ['src/**/*.scss'], { cwd: root, stdio: 'pipe' });
});
