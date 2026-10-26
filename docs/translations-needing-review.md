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
| `fallback.page.title` | Not designed yet | de fr es da nl no sv pl it | No headless key. Heading of the whole-page fallback (login, registration, error pages without a Helse template); `it` uses the feminine form for "pagina". |
| `styleguide.*` (62 keys: page and section titles, intros, sample texts) | e.g. `styleguide.title` = Design system; `styleguide.type.sample.display` = Discover better care, closer to home | de fr es da nl no sv pl it | The styleguide is a reference page for sales and partners. The type sample texts reuse headless styleguide copy (`styleguide/page.tsx`), translated for this package; the rest has no headless equivalent. Terms such as "ghost" button, "on dark" and "prose" (the CSS class name) are the least certain. |
| `styleguide.cards.*` (11 keys: section title and intro, sample card texts and tag names) | e.g. `styleguide.cards.sample_title` = Five habits for a healthier heart; `styleguide.cards.sample_role` = Head of Research | de fr es da nl no sv pl it | Sample content for the Cards section of the styleguide; no headless equivalent. `sample_person` (Maria Lind) is a name and identical in every locale. `sample_role` uses the feminine form where the language marks gender (de, fr, es, pl). |
| `styleguide.faq.*` (11 keys: section title and intro, three sample questions and answers) | e.g. `styleguide.faq.q1` = How do I book an appointment? | de fr es da nl no sv pl it | Sample content for the FAQ section of the styleguide; no headless equivalent. `eyebrow.faq`, `empty.faq` and `empty.faqAnswer` are headless keys with the headless wording and are not listed. Terms for the accordion title (Akkordeon, harmonika, trekkspill, dragspel, fisarmonica) and for a referral (fr "lettre d'adressage", es "volante", it "impegnativa") are the least certain. |
| `richtext.campaignTitle` | Qualifio campaign | de fr es da nl no sv pl it | Accessible name of the Qualifio campaign iframe; headless hard-codes the English "Qualifio campaign" as the iframe title, so there is no translated source. |
| `file.unit.b`, `file.unit.kb`, `file.unit.mb`, `file.unit.gb` | B, KB, MB, GB | de fr es da nl no sv pl it | File size units after the number (components/_macros `file_size`). Headless hard-codes the English units. Written as fr o/Ko/Mo/Go; da/no/sv kB (the Nordic SI spelling); the rest keep B/KB/MB/GB. |
| `form.captchaReload`, `form.captchaFailed`, `form.redirecting` | Show a new code; The code image could not be loaded. Reload the page to try again.; Redirecting… If nothing happens, follow this link. | de fr es da nl no sv pl it | Form Builder captcha reload button, the message its captcha script shows when the image fails, and the link on the redirect page after a submission. Headless has no captcha image (it uses a honeypot) and no redirect page, so there is no source. "Code" was chosen over "captcha" as the plainer word. |
| `section.default`, `sectionEyebrow.default`, `section.product`, `sectionEyebrow.product` | Results; Search; Products; Product | de fr es da nl no sv pl it | Search page group headings for a content type with no key of its own (a partner's `event`) and for `product`, which headless has no `section.*` key for. They reuse headless wording: `search.resultsFallback`, `search.eyebrow`, `products.h1` and `eyebrow.productDefault`. The other `search.*`, `section.*`, `sectionEyebrow.*` and `count.results` keys are headless's, with `{q}`/`{count}` written `%q%`/`%count%`. |
| `search.kbdEsc` | Esc | de fr es da nl no sv pl it | Key cap of the Escape key in the search overlay's hint footer. Headless hard-codes `Esc`; it is a key label, kept as `Esc` in every locale (German keyboards also print Esc). The other overlay keys (`search.dialogTitle`, `search.queryLabel`, `search.close`, `search.hint`, `search.error`, `search.empty`, `search.viewAll`, `search.resultsLabel`, `search.navigate`, `search.open`, `search.kbdClose`) are headless's, with `{query}`/`{count}` written `%query%`/`%count%`. |
| `forbidden.eyebrow`, `forbidden.heading`, `forbidden.message`, `forbidden.home`, `forbidden.login` | Error 403; You don’t have access to this page.; This page is restricted. If you think you should be able to see it, log in with a different account or head back home.; Back to home; Log in | de fr es da nl no sv pl it | The 403 page (`exceptions/403.html.twig`). Headless has no 403 page, so there is no source; the wording follows its `notFound.*` tone and `forbidden.home` repeats `notFound.home` in each locale. The `notFound.*` and `error.generic.*`, `error.retry`, `error.home` keys on the 404 and 500 pages are headless's. |

Not listed: `logo.title`, `logo.alt` and `footer.social.*` hold brand names (Helse, LinkedIn, Instagram, Facebook, X)
and are identical in every locale. `search.link` reuses headless `search.metaTitle` (the noun "Search"), since it labels
an icon link to the search page.

Plural keys (`count.items`, `count.postsNewest`) use Symfony's `one|other` pipe form (Polish `one|few|many`) instead of
headless's ICU objects; the wording is headless's, only the syntax changed (the Polish fractional `other` form is dropped).
