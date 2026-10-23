# Translations needing review

Catalogues: `src/bundle/Resources/translations/helse.<locale>.xlf` for `en de fr es da nl no sv pl it`.

Most keys reuse the headless frontend's dictionaries (`headless-demo/frontend/lib/i18n/*.ts`), matched by meaning;
those were reviewed there and are not listed. The keys below had no headless equivalent, or the headless text had a
different meaning, so their translations were written for this package and need a native speaker's review.

| Key | en | Written fresh in | Note |
|---|---|---|---|
| `footer.builtOn` | Built on Ibexa DXP. | de fr es da nl no sv pl it | Adapted from headless "A headless demo built on Ibexa DXP."; this set is server-rendered, so "headless demo" is dropped. |
| `footer.privacy` | Privacy policy | de fr es da nl no sv pl it | No headless key. |
| `footer.terms` | Terms and conditions | de fr es da nl no sv pl it | No headless key. |
| `fallback.untitled` | Untitled | de fr es da nl no sv pl it | No headless key. |
| `fallback.read_more` | Read more | de fr es da nl no sv pl it | No headless key. |
| `fallback.block.lead` | This block type has no Helse template yet. | de fr es da nl no sv pl it | Adapted from headless `block.unsupportedLead` ("…no renderer in this frontend yet"). |
| `fallback.any` | This section has no Helse template yet. | de fr es da nl no sv pl it | No headless key. |

Not listed: `logo.title`, `logo.alt` and `footer.social.*` hold brand names (Helse, LinkedIn, Instagram, Facebook, X)
and are identical in every locale. `search.link` reuses headless `search.metaTitle` (the noun "Search"), since it labels
an icon link to the search page.
