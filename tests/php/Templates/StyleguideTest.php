<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\DesignHelse\Controller\StyleguideController;
use Ibexa\DesignHelse\Styleguide\TokenCatalogue;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class StyleguideTest extends TemplateTestCase
{
    private const TEMPLATE = '@ibexadesign/styleguide/index.html.twig';

    /** Same variables the controller passes, so the test cannot drift from what production renders. */
    private function render_page(): string
    {
        return $this->render(self::TEMPLATE, [
            'scales' => TokenCatalogue::scales(),
            'semantic' => TokenCatalogue::semantic(),
            'state' => TokenCatalogue::state(),
            'fonts' => TokenCatalogue::fonts(),
            'type_scale' => TokenCatalogue::typeScale(),
            'radii' => TokenCatalogue::radii(),
            'shadows' => TokenCatalogue::shadows(),
            'space' => TokenCatalogue::space(),
            'sizes' => TokenCatalogue::sizes(),
            'icons' => TokenCatalogue::icons(),
            'product_samples' => self::controller()->productSamples(),
            'account_samples' => self::controller()->accountSamples(),
            'portal_samples' => self::controller()->portalSamples(),
        ]);
    }

    private static function controller(?Environment $twig = null): StyleguideController
    {
        return new StyleguideController($twig ?? new Environment(new ArrayLoader()), new IdentityTranslator());
    }

    public function testEveryColourTokenHasASwatch(): void
    {
        $html = $this->render_page();
        $colours = [...TokenCatalogue::semantic(), ...TokenCatalogue::state(), ...array_merge(...array_values(TokenCatalogue::scales()))];

        self::assertNotEmpty($colours);
        foreach ($colours as $name) {
            self::assertStringContainsString(sprintf('data-token="%s" data-kind="color"', $name), $html, $name);
        }
    }

    public function testEveryDocumentedTokenIsOnThePage(): void
    {
        $html = $this->render_page();

        foreach (TokenCatalogue::allTokens() as $name) {
            self::assertStringContainsString('<code>' . $name . '</code>', $this->codeSamples($html), $name);
        }
    }

    public function testEveryIconIsRendered(): void
    {
        $html = $this->render_page();

        foreach (TokenCatalogue::icons() as $name) {
            self::assertStringContainsString(sprintf('data-icon="%s"', $name), $html, $name);
        }
        self::assertSame(count(TokenCatalogue::icons()), preg_match_all('#class="styleguide-icon"#', $html));
        self::assertGreaterThanOrEqual(count(TokenCatalogue::icons()), substr_count($html, 'viewBox="0 0 24 24"'));
    }

    public function testButtonsInEveryVariantAndSize(): void
    {
        $html = $this->render_page();

        foreach (['primary', 'secondary', 'ghost'] as $variant) {
            foreach (['sm', 'md', 'lg'] as $size) {
                self::assertStringContainsString(sprintf('btn btn--%s btn--%s', $variant, $size), $html);
            }
        }
    }

    public function testLogoVariantsAndTones(): void
    {
        $html = $this->render_page();

        self::assertSame(4, preg_match_all('#<figure class="styleguide-logo#', $html));
        self::assertStringContainsString('logo--on-dark', $html);
        self::assertStringContainsString('logo--mark', $html);
    }

    public function testComponentSamples(): void
    {
        $html = $this->render_page();

        self::assertStringContainsString('class="prose"', $html);
        self::assertStringContainsString('<nav class="breadcrumbs"', $html);
        self::assertStringContainsString('class="language-switcher"', $html);
        self::assertStringContainsString('fallback-card', $html);
        self::assertStringContainsString('name="robots" content="noindex, nofollow"', $html);
    }

    public function testCardsSectionShowsEveryVariant(): void
    {
        $html = $this->render_page();

        self::assertSame(1, preg_match('#<section class="styleguide__section" aria-labelledby="sg-cards">(.*?)</section>#s', $html, $section));
        self::assertStringContainsString('id="sg-cards"', $section[1]);
        self::assertGreaterThanOrEqual(3, preg_match_all('#<article class="card[ "]#', $section[1]));
        self::assertMatchesRegularExpression('#<article class="card card--accent-\w+#', $section[1]);
        self::assertStringContainsString('card--wide', $section[1]);
        self::assertStringContainsString('card--rail', $section[1]);
        self::assertStringContainsString('card__avatar', $section[1]);
        self::assertStringContainsString('class="listing-grid', $section[1]);
        self::assertStringContainsString('class="section-heading"', $section[1]);
        self::assertStringContainsString('class="empty-state"', $section[1]);
        self::assertStringContainsString('class="meta-row', $section[1]);
        // The styleguide has no content to show: every card carries the image placeholder, never a photo.
        self::assertStringNotContainsString('<img', $section[1]);
    }

    /**
     * Phase 2 sections: field renderers, rich text (every custom tag and style, through the real templates), embeds,
     * form controls with errors, an open search overlay and the error page.
     */
    public function testPhaseTwoSectionsAreOnThePage(): void
    {
        $html = $this->render_page();
        $section = static function (string $id) use ($html): string {
            self::assertSame(1, preg_match('#<section class="styleguide__section" aria-labelledby="' . $id . '">(.*?)</section>\s*(?=<section|</div>)#s', $html, $m), $id);

            return $m[1];
        };

        $fields = $section('sg-fields');
        foreach (['field-string', 'field-text', 'field-number', 'field-boolean--yes', 'field-boolean--no', 'tag-list', 'field-link', 'field-authors', 'field-file', 'field-empty'] as $class) {
            self::assertStringContainsString($class, $fields, $class);
        }
        self::assertMatchesRegularExpression('#<time datetime="2026-01-15">#', $fields);

        $richtext = $section('sg-richtext');
        foreach (['rt-factbox', 'rt-cta', 'btn--secondary', 'rt-row', 'rt-card rt-card--brand', 'rt-card rt-card--success', 'rt-card rt-card--highlight', 'rt-card rt-card--muted', 'rt-video-link', 'rt-link-card', 'rt-placeholder'] as $class) {
            self::assertStringContainsString($class, $richtext, $class);
        }
        foreach (['rt-heading--1', 'rt-heading--6', 'prose-lead--large', 'prose-lead--medium', 'rt-button--dark', 'rt-button--gray'] as $class) {
            self::assertStringContainsString($class, $richtext, $class);
        }
        self::assertStringNotContainsString('<iframe', $richtext, 'no third-party frame on the styleguide');

        $embeds = $section('sg-embeds');
        self::assertStringContainsString('class="embed not-prose"', $embeds);
        self::assertStringContainsString('card--wide', $embeds);
        self::assertStringContainsString('class="embed-file not-prose"', $embeds);
        self::assertStringContainsString('class="embed-unavailable"', $embeds);

        $forms = $section('sg-forms');
        self::assertSame(2, substr_count($forms, 'aria-invalid="true"'));
        self::assertSame(2, substr_count($forms, 'class="helse-form__error" role="alert"'));
        self::assertStringContainsString('aria-describedby="sg-form-name_error1"', $forms);
        self::assertStringContainsString('helse-form__input--select', $forms);
        self::assertStringContainsString('helse-form__input--textarea', $forms);
        self::assertStringContainsString('helse-form__field--check', $forms);

        $overlay = $section('sg-overlay');
        self::assertStringContainsString('class="search-overlay__panel"', $overlay);
        self::assertSame(2, substr_count($overlay, 'class="search-overlay__option"'));
        self::assertStringNotContainsString('<dialog', $overlay, 'a static instance, not a second dialog');

        $error = $section('sg-error');
        self::assertStringContainsString('class="error-page error-page--brand"', $error);
        self::assertMatchesRegularExpression('#<h2 class="error-page__title">#', $error, 'the page keeps a single h1');
        self::assertSame(1, substr_count($html, '<h1'));
    }

    /**
     * Phase 3: the Page Builder parts that need no content (zone presentations, double headline, code block, a CTA
     * split card, the carousel shell with static slides) and a link to the block showcase page for the rest.
     */
    public function testPageBuilderSectionIsOnThePage(): void
    {
        $html = $this->render_page();
        self::assertSame(1, preg_match('#<section class="styleguide__section" aria-labelledby="sg-page-builder">(.*?)</section>\s*(?=<section class="styleguide__section")#s', $html, $m));
        $section = $m[1];

        foreach (['sg-page-builder', 'sg-pb-zones', 'sg-pb-headline', 'sg-code', 'sg-pb-cta', 'sg-pb-carousel'] as $id) {
            self::assertStringContainsString('id="' . $id . '"', $section, $id);
        }
        foreach (['band', 'band-wide', 'full', 'hero', 'muted'] as $presentation) {
            self::assertStringContainsString('class="landing__zone landing__zone--' . $presentation . '"', $section, $presentation);
        }
        // The href is the styleguide's own route with its tail swapped (checked on v6d: /en/forms/helse-block-showcase).
        self::assertMatchesRegularExpression('#<a class="btn btn--secondary btn--md" href="[^"]*">styleguide\.pageBuilder\.showcase</a>#', $section);
        // The real block templates, not copies of their markup.
        self::assertStringContainsString('class="block block--double_line_text', $section);
        self::assertStringContainsString('class="double-headline__title"', $section);
        self::assertStringContainsString('class="block block--tag', $section);
        self::assertStringContainsString('<code id="code-sg-sample">', $section);
        self::assertStringContainsString('class="cta cta--split"', $section);
        self::assertStringContainsString('class="btn btn--primary btn--md cta__button" href="#sg-page-builder"', $section);
        self::assertStringContainsString('data-helse="carousel"', $section);
        self::assertSame(3, substr_count($section, 'data-carousel-slide'));
        self::assertSame(3, substr_count($section, 'data-carousel-dot'));
        self::assertStringContainsString('card--wide', $section);
    }

    /**
     * Phase 4: the Commerce section, from sample ProductSummary objects (no content, no storefront): a card per
     * product state in the three card variants, the availability badges, both price sizes, a static variant selector,
     * the filter shell expanded and collapsed, the quantity stepper, a cart line, the checkout steps, the order status
     * tones and the saved list's empty state.
     */
    public function testCommerceSectionIsOnThePage(): void
    {
        $html = $this->render_page();
        self::assertSame(1, preg_match('#<section class="styleguide__section" aria-labelledby="sg-commerce">(.*)</section>\s*(?=<section class="styleguide__section" aria-labelledby="sg-accounts">)#s', $html, $m));
        $section = $m[1];

        foreach (['sg-commerce', 'sg-commerce-cards', 'sg-commerce-availability', 'sg-commerce-prices', 'sg-commerce-variants', 'sg-commerce-filters', 'sg-commerce-quantity', 'sg-commerce-cart-line', 'sg-commerce-checkout-steps', 'sg-commerce-status', 'sg-commerce-saved-list'] as $id) {
            self::assertStringContainsString('id="' . $id . '"', $section, $id);
        }

        // Seven states in the grid, plus a wide and a rail card.
        self::assertSame(9, substr_count($section, '<div class="product-card product-card--'));
        self::assertStringContainsString('product-card--wide', $section);
        self::assertStringContainsString('product-card--rail', $section);
        self::assertSame(9, substr_count($section, '<a class="card__link" href="#">'), 'every card title links to #');
        foreach (['inStock', 'low', 'out', 'noImage', 'noPrice', 'variants', 'discounted'] as $state) {
            self::assertStringContainsString('styleguide.commerce.sample.' . $state, $section, $state);
        }
        // The no-price card has no price row and no badge, never an empty one.
        self::assertSame(1, preg_match('#<a class="card__link" href="\#">styleguide\.commerce\.sample\.noPrice</a></h3>\s*</div>#', $section));
        self::assertStringContainsString('product.fromPrice', $section);
        self::assertStringContainsString('product.variantOptions', $section);
        self::assertStringContainsString('class="price__original"', $section);
        self::assertStringNotContainsString('<img', $section, 'no content, so every image slot is the placeholder');
        self::assertStringNotContainsString('ibexa-store-', $section, 'no storefront hook class');
        self::assertStringNotContainsString('ibexa-crt-', $section, 'no cart hook class');

        foreach (['in', 'low', 'out'] as $state) {
            self::assertStringContainsString('availability-badge availability-badge--' . $state, $section, $state);
        }
        self::assertStringContainsString('class="price price--card"', $section);
        self::assertStringContainsString('class="price price--page"', $section);

        self::assertStringContainsString('<fieldset class="variant-selector"', $section);
        self::assertSame(3, substr_count($section, 'role="radio"'));
        self::assertStringContainsString('href="#?variant=SG-VAR-60" role="radio" aria-checked="true" aria-current="true"', $section);

        self::assertSame(2, substr_count($section, '<section class="filter-shell"'));
        self::assertSame(1, substr_count($section, 'class="catalog-filters--collapsed"'));
        self::assertStringContainsString('aria-expanded="true" aria-controls="sg-filter-expanded-content"', $section);
        self::assertStringContainsString('aria-expanded="false" aria-controls="sg-filter-collapsed-content"', $section);
        self::assertStringContainsString('filter-pill filter-pill--active', $section);

        self::assertGreaterThanOrEqual(2, substr_count($section, '<div class="quantity-stepper">'));
        self::assertStringContainsString('class="cart-line" role="listitem"', $section);
        self::assertStringContainsString('cart.removeItem', $section);

        self::assertStringContainsString('<nav class="checkout-steps"', $section);
        self::assertSame(4, substr_count($section, '<li class="checkout-step'));
        self::assertSame(2, substr_count($section, 'checkout-step checkout-step--done'));
        self::assertStringContainsString('aria-current="step"', $section);

        foreach (['accent', 'success', 'danger', 'neutral'] as $tone) {
            self::assertStringContainsString('status-badge status-badge--' . $tone, $section, $tone);
        }
        self::assertStringContainsString('savedList.empty', $section);
        self::assertStringContainsString('savedList.emptyCta', $section);
    }

    /**
     * Phase 5: the Accounts, Portal, Catalog (no storefront) and Variants sections, in that order after Commerce and last
     * on the page.
     */
    public function testPhaseFiveSectionsFollowCommerceInOrder(): void
    {
        $html = $this->render_page();
        preg_match_all('#<section class="styleguide__section" aria-labelledby="([\w-]+)">#', $html, $m);

        self::assertSame(['sg-commerce', 'sg-accounts', 'sg-portal', 'sg-catalog', 'sg-variants'], array_slice($m[1], -5));
        foreach (['sg-accounts', 'sg-accounts-card', 'sg-accounts-password', 'sg-accounts-flashes', 'sg-accounts-settings', 'sg-portal', 'sg-portal-menu', 'sg-portal-tiles', 'sg-portal-members', 'sg-portal-address', 'sg-portal-orders', 'sg-catalog', 'sg-variants'] as $id) {
            self::assertSame(1, substr_count($html, 'id="' . $id . '"'), $id);
        }
        self::assertSame(1, substr_count($html, '<h1'), 'the page keeps a single h1');
    }

    /** The auth kit's real templates: two cards (idle, error) under the page's h1, password fields, flashes, settings. */
    public function testAccountsSectionUsesTheAuthKit(): void
    {
        $section = $this->section('sg-accounts', 'sg-portal');

        self::assertSame(2, substr_count($section, '<section class="auth-card"'));
        self::assertStringContainsString('<h4 class="auth-card__title" id="sg-auth-idle-title">auth.signIn.title</h4>', $section);
        self::assertStringContainsString('<h4 class="auth-card__title" id="sg-auth-error-title">auth.signIn.title</h4>', $section);
        self::assertSame(1, substr_count($section, 'class="auth-card__error helse-form__error helse-form__error--form" role="alert">styleguide.accounts.sample.error<'));
        // The error card keeps the username, as the login page does.
        self::assertMatchesRegularExpression('#id="sg-auth-error-username"[^>]*value="maria\.lind"[^>]*aria-invalid="true"#', $section);
        self::assertSame(4, substr_count($section, 'data-helse="password-toggle"'), 'one per card, two samples');
        self::assertStringContainsString('aria-describedby="sg-password-invalid_error1"', $section);
        self::assertStringContainsString('<p id="sg-password-invalid_error1" class="helse-form__error" role="alert">styleguide.accounts.sample.passwordError</p>', $section);
        self::assertStringNotContainsString('type="submit"', $section, 'the sample forms submit nowhere');

        foreach (['success', 'danger', 'neutral'] as $tone) {
            self::assertStringContainsString('<div class="notice notice--' . $tone . '" role="status">', $section, $tone);
        }

        self::assertStringContainsString('<section class="settings-group" aria-labelledby="settings-group-sg-preferences">', $section);
        self::assertStringContainsString('<h4 class="settings-group__title" id="settings-group-sg-preferences">styleguide.accounts.sample.group</h4>', $section);
        self::assertSame(2, substr_count($section, '<div class="settings-list__row">'));
        self::assertStringContainsString('settings-group--password', $section);
    }

    /** Static portal markup from sample data, without the corporate-account hook classes. */
    public function testPortalSectionShowsEveryPart(): void
    {
        $section = $this->section('sg-portal', 'sg-catalog');

        self::assertStringContainsString('<nav class="portal__menu" aria-label="portal.menu">', $section);
        self::assertSame(1, substr_count($section, 'aria-current="page"'));
        self::assertSame(2, substr_count($section, 'class="portal-menu__group"'));
        self::assertSame(2, substr_count($section, '<div class="portal-stat">'));

        self::assertStringContainsString('<table class="table members-table">', $section);
        self::assertStringContainsString('Maria Lind', $section);
        self::assertStringContainsString('status-badge status-badge--success">portal.member.status.active', $section);
        self::assertStringContainsString('status-badge status-badge--neutral">portal.member.status.inactive', $section);
        self::assertStringContainsString('portal.member.action.deactivate', $section);
        self::assertStringContainsString('portal.member.action.activate', $section);
        self::assertSame(2, substr_count($section, 'portal.member.changeRole'));

        self::assertStringContainsString('<article class="portal-card address-card address-card--default">', $section);
        self::assertStringContainsString('Karl Johans gate 1<br>', $section);
        self::assertStringContainsString('styleguide.portal.sample.addressName', $section);

        self::assertStringContainsString('<div class="block block--orders">', $section);
        self::assertSame(1, preg_match('#<div class="block block--orders">(.*?)</table>#s', $section, $orders));
        self::assertSame(2, substr_count($orders[1], '<tr class="table__row">'));
        self::assertStringContainsString('status-badge--accent">order.status.pending', $orders[1]);
        self::assertStringContainsString('status-badge--success">order.status.completed', $orders[1]);

        self::assertStringNotContainsString('ibexa-ca-', $section, 'no corporate-account hook class');
        self::assertStringNotContainsString('<dialog', $section);
    }

    /** The no-storefront catalog's real filter form, a GET form to the page itself, and three sample cards. */
    public function testCatalogSectionHasTheNoStorefrontFilterForm(): void
    {
        $section = $this->section('sg-catalog', 'sg-variants');

        self::assertSame(1, preg_match('#<form method="get" action="([^"]*)" class="catalog__form">#', $section, $form));
        self::assertSame('/en/listing', $form[1], 'the page the form is on (the styleguide)');
        self::assertSame(3, substr_count($section, 'name="type[]"'));
        self::assertMatchesRegularExpression('#value="vitamins" checked#', $section);
        self::assertStringContainsString('name="availability" value="in"', $section);
        self::assertStringContainsString('aria-controls="sg-catalog-filters-content"', $section);
        self::assertStringContainsString('<button type="submit" class="btn btn--primary btn--md filter-shell__submit" data-helse-filter-submit>', $section);
        self::assertStringNotContainsString('data-helse="catalog-filters"', $section, 'no script submits on every click');
        self::assertSame(3, substr_count($section, '<div class="product-card product-card--'));
        self::assertStringContainsString('count.products', $section);
    }

    public function testVariantsSectionShowsTheThreeColorSurfaces(): void
    {
        $section = $this->section('sg-variants', null);

        self::assertStringContainsString('class="styleguide-variants"', $section);
        foreach (['--background', '--surface-muted', '--surface'] as $token) {
            self::assertStringContainsString('<figure class="styleguide-variants__swatch" data-token="' . $token . '">', $section, $token);
        }
        self::assertSame(3, substr_count($section, '<figure'));
    }

    public function testAccountAndPortalSamplesAreFormattedData(): void
    {
        $account = self::controller()->accountSamples();
        self::assertSame('sg-preferences', $account['grouped_settings'][0]['identifier']);
        self::assertSame(['sg-language', 'sg-date-format'], array_keys($account['value_definitions']));
        foreach ($account['grouped_settings'][0]['settings'] as $setting) {
            self::assertTrue(method_exists($account['value_definitions'][$setting['identifier']], 'getDisplayValue'), $setting['identifier']);
        }
        self::assertSame('styleguide.accounts.sample.languageValue', $account['value_definitions']['sg-language']->getDisplayValue('en'));

        $portal = self::controller()->portalSamples();
        self::assertSame([true, false], array_column($portal['members'], 'active'));
        self::assertSame(['company_admin', 'company_buyer'], array_column($portal['members'], 'role'));
        self::assertSame(['pending', 'completed'], array_column($portal['orders'], 'status'));
        self::assertSame($portal['orders'][0]['date'], $portal['last_order']);
        self::assertMatchesRegularExpression('/€|EUR/', $portal['total']);
        self::assertMatchesRegularExpression('/2026/', $portal['last_order'], 'formatted in PHP, never a DateTime');
    }

    /** The markup of one styleguide section, up to the next one (or the end of the page). */
    private function section(string $id, ?string $next): string
    {
        $html = $this->render_page();
        $end = $next === null ? '(?=</div>)' : '(?=<section class="styleguide__section" aria-labelledby="' . $next . '">)';
        self::assertSame(1, preg_match('#<section class="styleguide__section" aria-labelledby="' . $id . '">(.*?)</section>\s*' . $end . '#s', $html, $m), $id);

        return $m[1];
    }

    public function testProductSamplesCoverEveryState(): void
    {
        $samples = self::controller()->productSamples();

        self::assertSame(['in_stock', 'low', 'out', 'no_image', 'no_price', 'variants', 'discounted'], array_keys($samples));
        foreach ($samples as $summary) {
            self::assertNull($summary->content);
            self::assertNull($summary->image);
        }
        self::assertSame('in', $samples['in_stock']->availability);
        self::assertSame(['low', 4], [$samples['low']->availability, $samples['low']->stock]);
        self::assertSame('out', $samples['out']->availability);
        self::assertNull($samples['no_price']->price);
        self::assertNull($samples['no_price']->availability);
        self::assertTrue($samples['variants']->isFromPrice);
        self::assertGreaterThan(0, $samples['variants']->variantCount);
        self::assertNotNull($samples['discounted']->originalPrice);
        // Formatted in PHP, never a bare number.
        self::assertMatchesRegularExpression('/€|EUR/', (string)$samples['in_stock']->price);
    }

    public function testNoHexColourIsWrittenInTheTemplate(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/styleguide/index.html.twig');

        self::assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b(?![\w-])(?!\s*\})/', preg_replace('/\{#.*?#\}|href="#[\w-]+"|uri: \'#[\w-]+\'|href: \'#[\w-]+\'/s', '', $source)));
    }

    public function testControllerRendersTheStyleguideTemplate(): void
    {
        $twig = new Environment(new ArrayLoader(['@ibexadesign/styleguide/index.html.twig' => '{{ scales|length }}-{{ icons|length }}']));
        $response = self::controller($twig)();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('3-40', $response->getContent());
    }

    /** Names appear as `<code>` produced from data; other markup around them is irrelevant here. */
    private function codeSamples(string $html): string
    {
        preg_match_all('#<code[^>]*>[^<]*</code>#', $html, $m);

        return implode('', array_map(static fn (string $c): string => preg_replace('#<code[^>]*>#', '<code>', $c), $m[0]));
    }
}
