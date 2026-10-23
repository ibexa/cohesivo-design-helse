# Public assets: SCSS, JS and fonts

Built by Encore through `../encore/ibexa.config.js` into two entries, `helse-styles` (`scss/helse.scss`) and `helse-js` (`js/helse.js`). Run `php bin/console assets:install` so the fonts are served, and build with `configName=ibexa yarn ibexa:dev`.

## SCSS

```
scss/helse.scss        entry; order matters (tokens, base, components)
scss/_generator.scss   reads Ibexa's public/variables.scss through the `helse-generator-variables` alias
scss/tokens/           the only place with colour, spacing, radius, shadow and type values
scss/base/             fonts, reset, grid, prose, motion, page
scss/components/       one partial per component, using tokens only
```

- **Tokens** (`tokens/`) are CSS custom properties: raw scales (`_raw`), a semantic light layer (`_semantic`), type scale and radii (`_type`), and dark overrides (`_dark`) under `html[data-theme="dark"]`. Values are copied verbatim from the headless app's `globals.css`, so both frontends match. `_derived.scss` builds the brand, accent and ink scales from the generator colours (see the root README for the mapping).
- Components never hard-code a colour or size; stylelint enforces the rules (`npm run lint:scss`).
- To restyle for a prospect, change `public/variables.scss` of the project, or in a prospect theme override tokens on `:root` (for example `--font-sans`).

## JS

`js/helse.js` loads small modules, none with a dependency (no jQuery, no CDN): `theme-toggle` (light/dark, stored in `localStorage` as `helse-theme`, set as `data-theme` on `<html>`, applied before paint by an inline script in `layout/_no_fouc_script.html.twig`), `mobile-nav`, `nav-progress` and `styleguide`. The menu and the theme (through `prefers-color-scheme`) also work with JavaScript off. Tests: `npm test`.

## Fonts

`fonts/` holds self-hosted variable woff2 files for Hanken Grotesk (`--font-sans`) and Fraunces (`--font-serif`), latin and latin-ext subsets, normal and italic, declared in `scss/base/_fonts.scss`. Both are SIL OFL 1.1; licence texts are `fonts/LICENSE-*.txt`, provenance and update steps are in `THIRD_PARTY.md` at the repository root.
