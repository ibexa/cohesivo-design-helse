// Enforces the package rule that colours and spacing/type sizes come only from the tokens in
// src/bundle/Resources/public/scss/tokens/. Raw hex and px values are allowed there (and in the
// generator bridge, which holds the Helse fallback colours) and nowhere else.
const TOKEN_SOURCES = ['**/scss/tokens/**/*.scss', '**/scss/_generator*.scss'];

export default {
    extends: ['stylelint-config-standard-scss'],
    rules: {
        'color-no-hex': true,
        'declaration-property-value-disallowed-list': {
            '/^(margin|padding|gap|row-gap|column-gap|font-size)/': [/\d+(\.\d+)?px/],
        },
        // BEM modifiers (`.btn--primary`) are the class convention for the Twig templates.
        'selector-class-pattern': [
            '^[a-z][a-z0-9]*(-[a-z0-9]+)*(__[a-z0-9]+(-[a-z0-9]+)*)?(--[a-z0-9]+(-[a-z0-9]+)*)?$',
            { message: 'Expected kebab-case class with optional BEM __element / --modifier' },
        ],
        // Shadows are copied verbatim from headless globals.css, legacy rgba() notation included.
        'color-function-notation': null,
        'color-function-alias-notation': null,
        'alpha-value-notation': null,
        // A leading underscore marks a Sass module-private member; it is not exported by @use.
        'scss/dollar-variable-pattern': '^_?[a-z][a-z0-9]*(-[a-z0-9]+)*$',
        'scss/at-mixin-pattern': '^_?[a-z][a-z0-9]*(-[a-z0-9]+)*$',
        'scss/at-function-pattern': '^_?[a-z][a-z0-9]*(-[a-z0-9]+)*$',
        'scss/dollar-variable-empty-line-before': null,
        // Blank `//` lines separate paragraphs in the explanatory comments.
        'scss/comment-no-empty': null,
        // iOS Safari still needs the prefixed form to stop landscape font inflation.
        'property-no-vendor-prefix': [true, { ignoreProperties: ['/text-size-adjust/'] }],
        // Tokens are wired by name from maps; a custom-property name pattern adds nothing.
        'custom-property-pattern': null,
    },
    overrides: [
        {
            files: TOKEN_SOURCES,
            rules: {
                'color-no-hex': null,
                // Hex values are copied verbatim from headless (#ffffff, not #fff).
                'color-hex-length': null,
                // The WCAG luminance formula needs its exact constants (0.04045).
                'number-max-precision': 5,
                'declaration-property-value-disallowed-list': null,
            },
        },
    ],
};
