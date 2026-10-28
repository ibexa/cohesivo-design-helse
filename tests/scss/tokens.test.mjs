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
    bright: compileWith('bright'),
};

// Sass drops the optional quotes around attribute values; `[data-theme=dark]` is the same selector.
const DARK_MEDIA = /@media \(prefers-color-scheme: dark\)\s*\{\s*:root:not\(\[data-theme="?light"?\]\)\s*\{/;
// The explicit-dark rule also selects the dark Site Factory design (`data-default-theme="dark"` on <html>) unless the
// visitor picked light, so that design is dark before, and without, any script.
const DARK_DEFAULT = /:root\[data-default-theme="?dark"?\]:not\(\[data-theme="?light"?\]\)/;
const DARK_ATTR = new RegExp(`:root\\[data-theme="?dark"?\\](?:,\\s*${DARK_DEFAULT.source})?\\s*\\{`);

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
    // Only token values must be verbatim; component rules may still use color-mix() for alpha tints.
    assert.doesNotMatch(css.helse, /^\s*--[\w-]+:[^;{}]*color-mix\(/m);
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
    // #ff0000 is 4.0:1 on the light page, short of AA, so hover falls back to the on-tint brand colour.
    assert.match(css.teal, /--link-hover: var\(--brand-on-tint\);/);
    assert.match(css.teal, /--ink-900: #000000;/);
    assert.match(css.teal, /--foreground: var\(--ink-900\);/);
});

test('both dark blocks exist in every output', () => {
    for (const [name, output] of Object.entries(css)) {
        assert.match(output, DARK_MEDIA, `${name}: prefers-color-scheme block`);
        assert.match(output, DARK_ATTR, `${name}: data-theme block`);
    }
});

test('the dark design is dark without JavaScript: data-default-theme shares the explicit-dark rule', () => {
    for (const [name, output] of Object.entries(css)) {
        // One rule, one token block: the dark-default selector is in the explicit-dark selector list.
        assert.match(output, new RegExp(`:root\\[data-theme="?dark"?\\],\\s*${DARK_DEFAULT.source}\\s*\\{`), `${name}: selector list`);
        assert.equal(output.match(new RegExp(`${DARK_DEFAULT.source}\\s*\\{`, 'g')).length, 1, `${name}: no second dark token block`);
    }
});

test('every explicit-dark component rule also selects the dark design, so nothing stays light on its dark page', () => {
    // A rule for `:root[data-theme=dark] .x` (a raw light step swapped for a dark surface, the toggle's moon glyph)
    // must also apply under `data-default-theme="dark"`, or that element keeps its light look on the dark tokens.
    for (const rule of css.helse.matchAll(/([^{}]*:root\[data-theme="?dark"?\][^{}]*)\{/g)) {
        const selectors = rule[1].split(',').map((selector) => selector.trim());
        for (const selector of selectors.filter((s) => /data-theme="?dark"?/.test(s) && !/data-helse-variant/.test(s))) {
            const expected = selector.replace(/:root\[data-theme="?dark"?\]/, ':root[data-default-theme=dark]:not([data-theme=light])');
            assert.ok(selectors.includes(expected), `${selector} has no data-default-theme twin`);
        }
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
        'primary-text', 'muted-foreground-on-muted',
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

test('the low-stock warning colour is headless amber-500 and the same in dark', () => {
    for (const [fixture, output] of Object.entries(css)) {
        assert.match(output, /--warning-500: #f59e0b;/, `${fixture}: --warning-500`);
        assert.match(output, /--warning: var\(--warning-500\);/, `${fixture}: --warning`);
        for (const dark of [block(output, DARK_MEDIA), block(output, DARK_ATTR)]) {
            assert.doesNotMatch(dark, /--warning(-500)?:/, `${fixture}: dark keeps the light warning`);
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

// --- WCAG contrast on the compiled output ------------------------------------
// Custom properties from the light :root blocks, optionally overlaid with the dark block.
const tokens = (output, dark = false) => {
    const map = {};
    const collect = (body) => {
        for (const [, name, value] of body.matchAll(/--([\w-]+):\s*([^;]+);/g)) {
            map[name] = value.trim();
        }
    };
    const light = output.split(/@media|:root\[data-theme/)[0];
    for (const [, body] of light.matchAll(/:root\s*\{([^}]*)\}/g)) {
        collect(body);
    }
    if (dark) {
        collect(block(output, DARK_ATTR));
    }

    return map;
};

// Resolves var() references, then lets Sass evaluate color-mix(in oklch, …) with color.mix(),
// which uses the same OKLCH interpolation and gamut mapping as the browser.
const rgb = (map, name) => {
    let value = map[name];
    while (/var\(--/.test(value)) {
        value = value.replace(/var\(--([\w-]+)\)/g, (_, ref) => map[ref]);
    }
    // Innermost first: each mix is evaluated to rgb() before the one around it, so nested mixes (dark surfaces
    // derived from derived brand steps) resolve too.
    const mix = /color-mix\(in (\w+), ([^(),]+|rgb\([^()]*\)) ([\d.]+%), ([^(),]+|rgb\([^()]*\))\)/;
    while (mix.test(value)) {
        value = value.replace(mix, (_, space, a, pct, b) => {
            const [r, g, bl] = channels(`color.mix(${a}, ${b}, ${pct}, $method: ${space})`);

            return `rgb(${r}, ${g}, ${bl})`;
        });
    }

    return channels(value);
};

const channels = (value) => {
    const out = sass.compileString(`@use 'sass:color';
        $c: color.to-gamut(${value}, $space: rgb, $method: local-minde);
        a { r: color.channel($c, 'red', $space: rgb); g: color.channel($c, 'green', $space: rgb); b: color.channel($c, 'blue', $space: rgb); }`).css;

    return ['r', 'g', 'b'].map((ch) => Number(out.match(new RegExp(`${ch}: ([\\d.]+)`))[1]));
};

const luminance = (channels) => {
    const [r, g, b] = channels.map((c) => {
        const v = c / 255;
        return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

const contrast = (map, fg, bg) => {
    const [a, b] = [luminance(rgb(map, fg)), luminance(rgb(map, bg))];

    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
};

for (const fixture of ['helse', 'teal', 'bright']) {
    test(`${fixture}: text on filled surfaces reaches WCAG AA (4.5:1) in light and dark`, () => {
        const light = tokens(css[fixture]);
        const dark = tokens(css[fixture], true);

        assert.ok(contrast(light, 'primary-foreground', 'primary') >= 4.5, `light primary ${contrast(light, 'primary-foreground', 'primary')}`);
        assert.ok(contrast(dark, 'primary-foreground', 'primary') >= 4.5, `dark primary ${contrast(dark, 'primary-foreground', 'primary')}`);
        assert.ok(contrast(light, 'accent-foreground', 'accent') >= 4.5, `light accent ${contrast(light, 'accent-foreground', 'accent')}`);
        assert.ok(contrast(dark, 'accent-foreground', 'accent') >= 4.5, `dark accent ${contrast(dark, 'accent-foreground', 'accent')}`);
    });
}

for (const fixture of ['helse', 'teal', 'bright']) {
    test(`${fixture}: primary as text and muted text on muted fills reach WCAG AA in light and dark`, () => {
        for (const map of [tokens(css[fixture]), tokens(css[fixture], true)]) {
            for (const surface of ['background', 'surface']) {
                const ratio = contrast(map, 'primary-text', surface);
                assert.ok(ratio >= 4.5, `primary-text on ${surface}: ${ratio}`);
            }
            const muted = contrast(map, 'muted-foreground-on-muted', 'surface-muted');
            assert.ok(muted >= 4.5, `muted-foreground-on-muted on surface-muted: ${muted}`);
        }
    });
}

for (const fixture of ['helse', 'teal', 'bright']) {
    test(`${fixture}: links reach WCAG AA on the page and on cards in light and dark`, () => {
        for (const map of [tokens(css[fixture]), tokens(css[fixture], true)]) {
            for (const name of ['link', 'link-hover', 'brand-on-tint']) {
                for (const surface of ['background', 'surface']) {
                    const ratio = contrast(map, name, surface);
                    assert.ok(ratio >= 4.5, `${name} on ${surface}: ${ratio}`);
                }
            }
        }
    });
}

test('a generator link colour that fails AA falls back to the on-tint brand colour', () => {
    const light = css.bright.split(/@media|:root\[data-theme/)[0];

    assert.doesNotMatch(light, /--link: #ffff00;/);
    assert.match(light, /--link: var\(--brand-on-tint\);/);
    // The bright hover colour passes and is kept.
    assert.match(light, /--link-hover: #4d4300;/);
});

test('helse keeps its link colours and the brand-600 on-tint colour', () => {
    const light = css.helse.split(/@media|:root\[data-theme/)[0];

    assert.match(light, /--link: #1c75bc;/);
    assert.match(light, /--link-hover: #154e80;/);
    assert.match(light, /--brand-on-tint: var\(--brand-600\);/);
});

test('helse primary text is the primary itself, as in headless', () => {
    assert.match(css.helse.split(/@media|:root\[data-theme/)[0], /--primary-text: var\(--primary\);/);
});

test('helse keeps white button text and the headless dark foreground', () => {
    assert.match(css.helse, /--primary-foreground: #ffffff;/);
    assert.match(block(css.helse, DARK_ATTR), /--primary-foreground: #0d223a;/);
});

test('teal primary does not get white text (4.24:1 fails AA)', () => {
    assert.doesNotMatch(tokens(css.teal)['primary-foreground'], /#ffffff/);
});

test('stylelint passes on the package scss', () => {
    execFileSync(path.join(root, 'node_modules/.bin/stylelint'), ['src/**/*.scss'], { cwd: root, stdio: 'pipe' });
});

test('on-dark logo pins the Helse dark hexes for helse and derived values for a non-helse brand', () => {
    const logo = (output) => block(output, /\.logo--on-dark\s*\{/);

    const helse = logo(css.helse);
    assert.match(helse, /--logo-cyan: #38c6ff;/);
    assert.match(helse, /--logo-blue: #4a97d6;/);
    assert.match(helse, /--logo-wordmark: #e7f2fb;/);

    const teal = logo(css.teal);
    assert.match(teal, /--logo-cyan: color-mix\(in oklch, var\(--accent-500\) 80%, white\);/);
    assert.match(teal, /--logo-blue: color-mix\(in oklch, var\(--brand-500\) 80%, white\);/);
    assert.match(teal, /--logo-wordmark: var\(--on-dark\);/);
});

// --- Site Factory color variant ----------------------------------------------
// `:root[data-helse-variant="color"]` tints the page and muted surfaces with the brand scale; the dark scheme has
// its own tinted pair under a selector that outranks the light variant block.
const COLOR_LIGHT = /:root\[data-helse-variant="?color"?\]\s*\{/;
const COLOR_DARK_ATTR = /:root\[data-helse-variant="?color"?\]\[data-theme="?dark"?\]\s*\{/;
const COLOR_DARK_MEDIA = /@media \(prefers-color-scheme: dark\)\s*\{\s*:root\[data-helse-variant="?color"?\]:not\(\[data-theme="?light"?\]\)\s*\{/;

const colorTokens = (output, dark = false) => {
    const map = tokens(output, dark);
    const overlay = (body) => {
        for (const [, name, value] of body.matchAll(/--([\w-]+):\s*([^;]+);/g)) {
            map[name] = value.trim();
        }
    };
    overlay(block(output, COLOR_LIGHT));
    if (dark) {
        overlay(block(output, COLOR_DARK_ATTR));
    }

    return map;
};

for (const fixture of ['helse', 'teal']) {
    test(`${fixture}: the color variant tints the background and muted surfaces with the brand scale`, () => {
        const light = block(css[fixture], COLOR_LIGHT);
        const darkAttr = block(css[fixture], COLOR_DARK_ATTR);
        const darkMedia = block(css[fixture], COLOR_DARK_MEDIA);

        for (const name of ['background', 'surface-muted']) {
            assert.match(light, new RegExp(`--${name}: `), `light --${name}`);
            assert.match(darkAttr, new RegExp(`--${name}: `), `dark --${name}`);
        }
        assert.equal(darkMedia.replace(/\s+/g, ' '), darkAttr.replace(/\s+/g, ' '));

        // The tint is visible: the tinted page differs from the plain one in both schemes.
        assert.notDeepEqual(rgb(colorTokens(css[fixture]), 'background'), rgb(tokens(css[fixture]), 'background'));
        assert.notDeepEqual(rgb(colorTokens(css[fixture], true), 'background'), rgb(tokens(css[fixture], true), 'background'));
        assert.notDeepEqual(rgb(colorTokens(css[fixture], true), 'surface-muted'), rgb(tokens(css[fixture], true), 'surface-muted'));
    });

    test(`${fixture}: text on the color variant's tinted surfaces reaches WCAG AA in light and dark`, () => {
        for (const map of [colorTokens(css[fixture]), colorTokens(css[fixture], true)]) {
            const foreground = contrast(map, 'foreground', 'background');
            assert.ok(foreground >= 4.5, `foreground on background: ${foreground}`);
            const muted = contrast(map, 'muted-foreground-on-muted', 'surface-muted');
            assert.ok(muted >= 4.5, `muted-foreground-on-muted on surface-muted: ${muted}`);
            // Not recomputed for the variant, so guarded here: links and brand text on the tinted page
            // (Helse primary on the light tinted page is 4.50:1, right at the limit).
            for (const name of ['primary-text', 'link', 'link-hover', 'brand-on-tint']) {
                const ratio = contrast(map, name, 'background');
                assert.ok(ratio >= 4.5, `${name} on background: ${ratio}`);
            }
        }
    });
}
