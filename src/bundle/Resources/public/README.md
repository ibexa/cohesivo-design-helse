# Public assets: SCSS, JS and fonts

Built by Encore through `../encore/ibexa.config.js` into two entries, `helse-styles` (`scss/helse.scss`) and `helse-js` (`js/helse.js`). Run `php bin/console assets:install` so the fonts are served, and build with `configName=ibexa yarn ibexa:dev`.

## SCSS

```
scss/helse.scss        entry; order matters (tokens, base, components)
scss/_generator.scss   reads Cohesivo's public/variables.scss through the `helse-generator-variables` alias
scss/tokens/           the only place with colour, spacing, radius, shadow and type values
scss/base/             fonts, reset, grid, prose, motion, page
scss/components/       one partial per component (chrome, cards, listing, hero, person, store, job, FAQ, form, search,
                       search overlay, rich text, embeds, fields, error page, styleguide), using tokens only
```

- **Tokens** (`tokens/`) are CSS custom properties: raw scales (`_raw`), a semantic light layer (`_semantic`), type scale and radii (`_type`), and dark overrides (`_dark`) under `html[data-theme="dark"]`. Values are copied verbatim from the headless app's `globals.css`, so both frontends match. `_derived.scss` builds the brand, accent and ink scales from the generator colours (see the root README for the mapping).
- Components never hard-code a colour or size; stylelint enforces the rules (`npm run lint:scss`).
- To restyle for a prospect, change `public/variables.scss` of the project, or in a prospect theme override tokens on `:root` (for example `--font-sans`).

## JS

`js/helse.js` loads small modules, none with a dependency (no jQuery, no CDN). Each exports `init(root)`, finds its elements by `data-helse="…"` and is safe to run twice on the same root:

| Module | What it does | Without JavaScript |
|---|---|---|
| `theme-toggle` | light/dark, stored in `localStorage` as `helse-theme`, set as `data-theme` on `<html>`, applied before paint by `layout/_no_fouc_script.html.twig` | follows `prefers-color-scheme` |
| `mobile-nav` | Escape closes the menu | a checkbox and `<label for>` controls |
| `nav-progress` | thin progress bar on slow navigations (180 ms delay) | nothing |
| `reveal` | fades `.reveal` content in once it scrolls into view (IntersectionObserver, threshold 0.12); listing grids stagger | everything is visible (also with reduced motion) |
| `accordion` | slides FAQ answers open and closed | native `<details>`/`<summary>` |
| `form-validation` | inline "required" and e-mail errors before a Form Builder form posts, in the server's markup | the server's errors after a native POST |
| `form-redirect` | follows a Form Builder redirect of an embedded form (the form page itself redirects with a meta refresh) | a link to follow |
| `search-overlay` | the ⌘K overlay: 2-character minimum, 250 ms debounce, 8 suggestions from `helse.search_suggest`, one `AbortController` per keystroke | the search icon is a link to the search page |
| `styleguide` | shows each token's computed value on the styleguide | values are left out |

Tests: `npm test`.

## Fonts

`fonts/` holds self-hosted variable woff2 files for Hanken Grotesk (`--font-sans`) and Fraunces (`--font-serif`), latin and latin-ext subsets, normal and italic, declared in `scss/base/_fonts.scss`. Both are SIL OFL 1.1; licence texts are `fonts/LICENSE-*.txt`, provenance and update steps are in `THIRD_PARTY.md` at the repository root.
