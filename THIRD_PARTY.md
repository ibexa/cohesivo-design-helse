# Third-party material

Everything in this package is MIT (see `LICENSE`) except the files listed here.

## Fonts — `src/bundle/Resources/public/fonts/`

Both families are licensed under the **SIL Open Font License 1.1**. The full licence
texts ship next to the font files. The fonts may be bundled and redistributed with
this MIT package; the OFL only forbids selling the fonts on their own and reusing
the reserved font names for modified versions.

| Family | Files | Licence text | Upstream |
|---|---|---|---|
| Hanken Grotesk (variable, `wght` 100–900, normal + italic) | `hanken-grotesk-{latin,latin-ext}-wght-{normal,italic}.woff2` | `LICENSE-HankenGrotesk.txt` | https://github.com/marcologous/hanken-grotesk |
| Fraunces (variable, `wght` 100–900, normal + italic) | `fraunces-{latin,latin-ext}-wght-{normal,italic}.woff2` | `LICENSE-Fraunces.txt` | https://github.com/undercasetype/Fraunces |

**Provenance.**

- Licence texts: `OFL.txt` from the google/fonts repository,
  `ofl/hankengrotesk/OFL.txt` and `ofl/fraunces/OFL.txt` (branch `main`, fetched 2026-10-23).
- Font binaries: google/fonts only publishes TTF, so the WOFF2 files were taken unmodified
  from the Fontsource builds of the same Google Fonts sources:
  `@fontsource-variable/hanken-grotesk@5.3.0` and `@fontsource-variable/fraunces@5.3.0`
  (npm, OFL-1.1), directory `files/`. They are split into Google Fonts' `latin` and
  `latin-ext` subsets; `base/_fonts.scss` declares the matching `unicode-range`s.
  Fraunces' extra axes (`opsz`, `SOFT`, `WONK`) are not included, matching the headless
  app, which loads only the `wght` axis via `next/font`.
- To update: `npm install -D @fontsource-variable/hanken-grotesk @fontsource-variable/fraunces`
  and copy the eight `*-{latin,latin-ext}-wght-{normal,italic}.woff2` files over.
