<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class FooterAndBreadcrumbsTest extends TemplateTestCase
{
    /**
     * @param array<string, string> $info project-information values; keys missing here are "not set"
     *
     * @return array<string, callable>
     */
    private static function projectInformation(array $info): array
    {
        return [
            'prototype_project_information_param' => static fn (string $key): string => $info[$key] ?? '',
            'prototype_project_information_param_exists' => static fn (string $key): bool => !empty($info[$key] ?? ''),
            // Every configured path leads somewhere unless a test says otherwise.
            'helse_path_resolves' => static fn (string $path): bool => true,
            'render' => static fn (): string => '',
        ];
    }

    /**
     * @param array<string, string> $social
     *
     * @return array<string, mixed>
     */
    private static function context(array $social = []): array
    {
        return ['ibexa' => (object)[
            'configResolver' => self::configResolver(['project_information.socialLinks' => $social]),
        ]];
    }

    public function testFooterOmitsEachProjectInformationRowThatIsNotSet(): void
    {
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), self::projectInformation(['email' => 'hi@helse.test']));

        self::assertStringContainsString('mailto:hi@helse.test', $html);
        self::assertStringNotContainsString('tel:', $html);
        self::assertSame(1, substr_count($html, 'footer__address-line'));
    }

    public function testFooterWithoutAnyContactDataRendersNoAddressBlock(): void
    {
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), self::projectInformation([]));

        self::assertStringNotContainsString('<address', $html);
    }

    public function testFooterRendersAllContactRowsAndPhoneHrefWithoutSpaces(): void
    {
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), self::projectInformation([
            'address' => 'Solligata 2, Oslo', 'email' => 'a@b.test', 'phone' => '+47 35 58 70 20',
        ]));

        self::assertStringContainsString('Solligata 2, Oslo', $html);
        self::assertStringContainsString('href="tel:+4735587020"', $html);
    }

    public function testFooterRendersOnDarkLogoAndSocialIconsWithTranslatedLabels(): void
    {
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(['linkedin' => 'https://li.test/helse']), self::projectInformation([]));

        self::assertStringContainsString('logo--on-dark', $html);
        self::assertStringContainsString('href="https://li.test/helse"', $html);
        self::assertStringContainsString('aria-label="footer.social.linkedin"', $html);
        foreach (['instagram', 'facebook', 'x'] as $network) {
            self::assertStringNotContainsString('footer.social.' . $network, $html);
        }
        self::assertSame(1, substr_count($html, 'class="footer__social"'));
        self::assertStringContainsString('rel="noreferrer noopener"', $html);
    }

    public function testFooterOmitsTheSocialListWhenNothingIsConfigured(): void
    {
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), self::projectInformation([]));

        self::assertStringNotContainsString('footer__socials', $html);
        self::assertStringNotContainsString('linkedin.com', $html);
    }

    public function testFooterLegalHrefsGoThroughTheSiteaccessPathHelper(): void
    {
        $functions = self::projectInformation(['privacy' => '/privacy-policy', 'terms' => 'https://x.test/t']);
        $functions['helse_siteaccess_path'] = static fn (string $p): string => '/en' . $p;
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), $functions);

        self::assertStringContainsString('href="/en/privacy-policy"', $html);
    }

    public function testFooterUsesTheProjectInformationItemForEmailAndLegalRelations(): void
    {
        $functions = self::projectInformation(['email' => 'config@helse.test', 'privacy' => '/privacy-policy']);
        $functions['helse_project_information'] = static fn (): array => [
            'email' => 'item@helse.test',
            'legal' => [
                'privacy' => (object)['id' => 401, 'contentInfo' => (object)['name' => 'Privacy']],
                'cookies' => (object)['id' => 403, 'contentInfo' => (object)['name' => 'Cookies']],
            ],
        ];
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), $functions);

        self::assertStringContainsString('mailto:item@helse.test', $html);
        self::assertStringNotContainsString('config@helse.test', $html);
        // Relation links are labelled with the target's name, like headless, and replace the configured paths.
        self::assertMatchesRegularExpression('#href="/location/401">Privacy</a>\s*<a class="footer__link" href="/location/403">Cookies</a>#', $html);
        self::assertStringNotContainsString('/privacy-policy', $html);
        self::assertStringNotContainsString('footer.privacy', $html);
        self::assertStringContainsString('footer__bottom--after-legal', $html);
    }

    public function testFooterLegalLinksOnlyForConfiguredPages(): void
    {
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), self::projectInformation(['privacy' => '/privacy-policy']));

        self::assertStringContainsString('href="/privacy-policy"', $html);
        self::assertStringContainsString('footer.privacy', $html);
        self::assertStringNotContainsString('footer.terms', $html);
    }

    public function testAConfiguredLegalPathThatLeadsNowhereIsLeftOut(): void
    {
        // The portal: no project information item under its root, and prototype-base's default paths are no page there.
        $functions = self::projectInformation(['privacy' => '/privacy-policy', 'terms' => 'https://x.test/t']);
        $functions['helse_path_resolves'] = static fn (string $path): bool => str_starts_with($path, 'https://');
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), $functions);

        self::assertStringNotContainsString('/privacy-policy', $html);
        self::assertStringNotContainsString('footer.privacy', $html);
        self::assertStringContainsString('href="https://x.test/t"', $html);
    }

    public function testFooterMenuColumnsComeFromTheMenuSubRequest(): void
    {
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), self::projectInformation([]));
        self::assertStringNotContainsString('footer__columns', $html);

        $functions = self::projectInformation([]);
        $functions['render'] = static fn (): string => '<div class="footer__column">About</div>';
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), $functions);
        self::assertStringContainsString('aria-label="nav.footer"', $html);
        self::assertStringContainsString('footer__column', $html);
    }

    public function testASectionWithoutChildrenIsALeafColumnWithNoEmptyList(): void
    {
        $item = static fn (int $id, string $name): object => (object)['id' => $id, 'depth' => 2, 'pathString' => '/1/2/' . $id . '/', 'contentInfo' => (object)['name' => $name]];
        $html = $this->render('@ibexadesign/navigation/footer.html.twig', ['menuItems' => ['topMenu' => [$item(10, 'About us'), $item(11, 'News')]]], [
            'prototype_param' => static fn (): array => [],
            // About us has children; News has none (the sub-request prints nothing but whitespace).
            'render' => static fn (array $reference): string => $reference['params']['parentLocationId'] === 10 ? '<ul class="footer__list"><li>Our Teams</li></ul>' : "\n  ",
        ]);

        self::assertMatchesRegularExpression('#<div class="footer__column">\s*<a class="footer__column-title" href="/location/10">\s*<span>About us</span><svg[^>]*footer__column-arrow#', $html);
        self::assertStringContainsString('<ul class="footer__list"><li>Our Teams</li></ul>', $html);
        self::assertMatchesRegularExpression('#<div class="footer__column footer__column--leaf">\s*<a class="footer__column-title" href="/location/11">\s*<span>News</span>#', $html);
        self::assertSame(1, substr_count($html, 'footer__list'));
    }

    /**
     * @return list<object>
     */
    private static function crumbs(int $n): array
    {
        $items = [];
        for ($i = 1; $i <= $n; ++$i) {
            $items[] = (object)['name' => 'Crumb ' . $i, 'contentInfo' => (object)['name' => 'Crumb ' . $i, 'mainLocation' => (object)['id' => 10 + $i]]];
        }

        return $items;
    }

    public function testBreadcrumbsRenderNavOrderedListWithCurrentPageUnlinked(): void
    {
        $html = $this->render('@ibexadesign/parts/breadcrumbs.html.twig', ['contentObjects' => self::crumbs(3)]);

        self::assertStringContainsString('aria-label="breadcrumb.label"', $html);
        self::assertSame(3, substr_count($html, '<li '));
        self::assertStringContainsString('<nav class="breadcrumbs"', $html);
        self::assertStringContainsString('<ol', $html);
        self::assertSame(2, substr_count($html, '<a '));
        self::assertStringContainsString('href="/location/11"', $html);
        self::assertSame(1, substr_count($html, 'aria-current="page"'));
        self::assertMatchesRegularExpression('#<span[^>]*aria-current="page"[^>]*>\s*Crumb 3\s*</span>#', $html);
        // The site root is "Home" (headless loadBreadcrumbs), not the root content's name.
        self::assertMatchesRegularExpression('#<a class="breadcrumbs__link"[^>]*>nav\.home</a>#', $html);
        self::assertStringNotContainsString('Crumb 1', $html);
        self::assertStringContainsString('Crumb 2', $html);
    }

    public function testBreadcrumbsWithASingleItemRenderNothing(): void
    {
        self::assertSame('', trim($this->render('@ibexadesign/parts/breadcrumbs.html.twig', ['contentObjects' => self::crumbs(1)])));
        self::assertSame('', trim($this->render('@ibexadesign/parts/breadcrumbs.html.twig', ['contentObjects' => []])));
    }

    public function testPagelayoutRendersBreadcrumbsOnlyOffTheSiteRoot(): void
    {
        $calls = [];
        $functions = ['prototype_render_breadcrumbs' => static function (object $location, bool $addCurrent = false) use (&$calls): string {
            $calls[] = [$location->id, $addCurrent];

            return '<nav class="crumbs-stub"></nav>';
        }];
        $templates = ['child.html.twig' => "{% extends '@ibexadesign/pagelayout.html.twig' %}"];

        $off = $this->render('child.html.twig', ['location' => (object)['id' => 55]], $functions, $templates);
        self::assertStringContainsString('crumbs-stub', $off);
        self::assertSame([[55, true]], $calls);

        $calls = [];
        $root = $this->render('child.html.twig', ['location' => (object)['id' => 2]], $functions, $templates);
        self::assertStringNotContainsString('crumbs-stub', $root);
        self::assertSame([], $calls);

        self::assertStringNotContainsString('crumbs-stub', $this->render('child.html.twig', [], $functions, $templates));
    }

    public function testPagelayoutRendersTheFooter(): void
    {
        $html = $this->render('@ibexadesign/pagelayout.html.twig', [], self::projectInformation([]));

        self::assertStringContainsString('<footer class="footer"', $html);
    }

    public function testFooterHomeLinkFallsBackToTheSiteaccessHomeWithoutARootLocation(): void
    {
        $html = $this->render('@ibexadesign/layout/footer.html.twig', self::context(), self::projectInformation([]) + [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ]);

        self::assertMatchesRegularExpression('#<a href="/en/" aria-label="nav.logoHome" class="footer__home">#', $html);
    }

    public function testPagelayoutRendersBreadcrumbsEverywhereWithoutARootLocation(): void
    {
        $functions = [
            'prototype_render_breadcrumbs' => static fn (): string => '<nav class="crumbs-stub"></nav>',
        ] + [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ];
        $templates = ['child.html.twig' => "{% extends '@ibexadesign/pagelayout.html.twig' %}"];

        self::assertStringContainsString('crumbs-stub', $this->render('child.html.twig', ['location' => (object)['id' => 2]], $functions, $templates));
        self::assertStringNotContainsString('crumbs-stub', $this->render('child.html.twig', [], $functions, $templates));
    }
}
