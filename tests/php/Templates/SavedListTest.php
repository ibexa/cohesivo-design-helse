<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\DesignHelse\Controller\SavedListController;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The saved list page (helse saved_list/index.html.twig), the localStorage wish list of installs without the wish
 * list bundle. Everything personal is client-side: the page HTML carries only the frame the script fills.
 */
final class SavedListTest extends TemplateTestCase
{
    private const string PAGE = '@ibexadesign/saved_list/index.html.twig';

    /**
     * @param list<string> $codes
     */
    private function page(bool $shared = false, array $codes = []): string
    {
        return $this->render(self::PAGE, ['shared' => $shared, 'shared_codes' => $codes]);
    }

    public function testThePageIsTheScriptHookWithTheProductsEndpointAndTheCountLabel(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<div class="saved-list" data-helse="saved-list" data-mode="personal" data-products-url="helse.saved_list_products\?" data-count-label="count.savedItems"#', $html);
        self::assertStringNotContainsString('data-items=', $html);
    }

    public function testWithoutJavaScriptTheListExplainsItNeedsIt(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<noscript>\s*<p class="notice notice--warning saved-list__nojs">savedList.needsJs</p>\s*</noscript>#', $html);
    }

    public function testThePersonalHeaderBandHasEyebrowTitleAndLead(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<p class="listing-header__eyebrow">savedList.eyebrow</p>\s*<h1 class="listing-header__title">savedList.h1</h1>\s*<div class="prose prose-lead listing-header__lead"><p>savedList.lead</p></div>#', $html);
        self::assertStringContainsString('<title>savedList.metaTitle · meta.site_name_fallback</title>', $html);
    }

    public function testTheLoadingRegionIsAPoliteStatusShownByTheScript(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<div class="saved-list__loading" role="status" aria-live="polite" data-saved-list-loading hidden>\s*<p class="saved-list__loading-text">savedList.loading</p>#', $html);
        self::assertSame(3, substr_count($html, 'saved-list__skeleton-card'));
    }

    public function testThePersonalToolbarHasCountClearShareAndExport(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<div class="saved-list__toolbar no-print" data-saved-list-toolbar hidden>#', $html);
        self::assertMatchesRegularExpression('#<p class="saved-list__count" data-saved-list-count></p>#', $html);
        self::assertMatchesRegularExpression('#<button type="button" class="saved-list__clear" data-saved-list-clear>savedList.clearAll</button>#', $html);
        self::assertMatchesRegularExpression('#<div class="saved-list__actions" data-slot="saved-list-actions">#', $html);
        self::assertMatchesRegularExpression('#<div class="saved-list__group" role="group" aria-label="share.heading" data-helse="saved-list-share"#', $html);
        self::assertMatchesRegularExpression('#<div class="saved-list__group" role="group" aria-label="export.heading"#', $html);
        foreach (['data-copied-label="share.copied"', 'share.copyLink', 'aria-label="share.share"', 'aria-label="share.email"', 'aria-label="share.whatsapp" target="_blank" rel="noopener noreferrer"', 'aria-label="share.x"',
            'data-email-subject="share.emailSubject"', 'data-email-body="share.emailBody"', 'export.print', 'export.csv',
            'data-csv-name="export.csvName"', 'data-csv-code="export.csvCode"', 'data-csv-type="export.csvType"', 'data-csv-price="export.csvPrice"'] as $needle) {
            self::assertStringContainsString($needle, $html);
        }
        // Without navigator.share the native button stays hidden.
        self::assertMatchesRegularExpression('#<button type="button" class="saved-list__icon-button" data-share-native aria-label="share.share" hidden>#', $html);
        self::assertStringNotContainsString('savedList.saveToMyList', $html);
    }

    public function testThePersonalEmptyStateLinksHome(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<div class="empty-state saved-list__empty" data-saved-list-empty hidden>.*savedList\.empty.*<a class="btn btn--primary btn--md" href="/location/2">savedList.emptyCta</a>#s', $html);
    }

    public function testTheGridAndThePrintListStartEmpty(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<div class="saved-list-print-root">\s*<ul class="saved-list__print" data-saved-list-print data-csv-name="export.csvName" data-csv-code="export.csvCode" data-csv-type="export.csvType" data-csv-price="export.csvPrice"></ul>\s*<div class="listing-grid listing-grid--cols-3 saved-list__grid" data-saved-list-grid></div>\s*</div>#', $html);
        self::assertStringNotContainsString('product-card', $html);
    }

    public function testTheTrailIsHomeAndSavedProductsAndIsNotPrinted(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<div class="no-print">\s*<nav class="breadcrumbs"#', $html);
        self::assertMatchesRegularExpression('#href="/location/2">nav.home</a>.*aria-current="page">savedList.h1</span>#s', $html);
    }

    public function testSharedModeHasItsOwnTitleAndTheSaveToMyListToolbar(): void
    {
        $html = $this->page(true, ['X', 'Y']);

        self::assertMatchesRegularExpression('#data-helse="saved-list" data-mode="shared" data-products-url="[^"]*" data-count-label="count.savedItems" data-items="X,Y"#', $html);
        self::assertMatchesRegularExpression('#<h1 class="listing-header__title">savedList.sharedTitle</h1>\s*<div class="prose prose-lead listing-header__lead"><p>savedList.sharedLead</p></div>#', $html);
        self::assertStringNotContainsString('savedList.eyebrow', $html);
        self::assertMatchesRegularExpression('#<button type="button" class="btn btn--primary btn--md" data-saved-list-merge>savedList.saveToMyList</button>#', $html);
        self::assertMatchesRegularExpression('#<span class="saved-list__merged" data-saved-list-merged hidden>.*savedList.saved</span>#s', $html);
        self::assertStringNotContainsString('savedList.clearAll', $html);
        self::assertStringNotContainsString('data-helse="saved-list-share"', $html);
        self::assertStringNotContainsString('data-saved-list-empty', $html);
        self::assertStringContainsString('<title>savedList.sharedTitle · meta.site_name_fallback</title>', $html);
    }

    public function testTheControllerSwitchesToSharedModeOnItems(): void
    {
        self::assertSame(['shared' => false, 'shared_codes' => []], $this->controllerContext(''));
        self::assertSame(['shared' => true, 'shared_codes' => ['X']], $this->controllerContext('?items=X'));
        self::assertSame(['shared' => true, 'shared_codes' => ['X', 'Y']], $this->controllerContext('?items=' . rawurlencode('X,<b>,Y,X')));
        self::assertSame(['shared' => false, 'shared_codes' => []], $this->controllerContext('?items=%20'));
        self::assertSame(['shared' => false, 'shared_codes' => []], $this->controllerContext('?items[]=X'));
    }

    public function testWithoutTheStorefrontTheHeaderActionsAreTheSavedListLink(): void
    {
        $html = $this->helseOnly('@helse/layout/header_actions.html.twig');

        self::assertMatchesRegularExpression('#<a href="helse.saved_list\?" class="icon-button saved-list-link" aria-label="savedList.indicatorAria">#', $html);
        self::assertStringContainsString('data-helse="saved-list-count" hidden', $html);
        self::assertSame('', trim($this->helseOnly('@helse/layout/header_actions.html.twig', ['helse_has_wishlist' => static fn (): bool => true])));
    }

    public function testTheToggleSwapsGlyphAndLabelsThroughDataAttributes(): void
    {
        $html = $this->render('@ibexadesign/components/product_save.html.twig', ['summary' => (object)['code' => 'A1', 'name' => 'Alpha']]);

        foreach (['data-label-add="savedList.add"', 'data-label-added="savedList.added"', 'data-aria-add="savedList.addAria"', 'data-aria-remove="savedList.removeAria"'] as $attribute) {
            self::assertStringContainsString($attribute, $html);
        }
        self::assertStringContainsString('save-toggle__glyph--off', $html);
        self::assertStringContainsString('save-toggle__glyph--on', $html);
        self::assertMatchesRegularExpression('#<span class="save-toggle__label sr-only" data-save-label>savedList.add</span>#', $html);
    }

    /**
     * The template context SavedListController renders with, for the given query string.
     *
     * @return array<string, mixed>
     */
    private function controllerContext(string $query): array
    {
        $twig = new Environment(new ArrayLoader([self::PAGE => '{{ {shared: shared, shared_codes: shared_codes}|json_encode|raw }}']));
        $response = (new SavedListController($twig))(Request::create('/en/_helse/list' . $query));

        return json_decode((string)$response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @var ?string the extra namespace that serves the helse theme alone, set for one render */
    private ?string $helseNamespace = null;

    /**
     * Renders a `@helse/…` template: the helse theme file itself, which helse_commerce shadows under `@ibexadesign`.
     *
     * @param array<string, callable> $functions
     */
    private function helseOnly(string $template, array $functions = []): string
    {
        $this->helseNamespace = 'helse';
        try {
            return $this->render($template, [], $functions);
        } finally {
            $this->helseNamespace = null;
        }
    }

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        if ($this->helseNamespace !== null && $loader instanceof ChainLoader) {
            $filesystem = new FilesystemLoader();
            $filesystem->addPath(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse', $this->helseNamespace);
            $loader->addLoader($filesystem);
        }
    }
}
