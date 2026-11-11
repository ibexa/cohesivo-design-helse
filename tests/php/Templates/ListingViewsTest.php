<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

/**
 * The listing full views: folder, careers, leadership, stores, blog_folder and landing_page.
 */
final class ListingViewsTest extends TemplateTestCase
{
    private const VIEWS = '@ibexadesign/full/';

    private static function folder(array $extra = []): FakeContent
    {
        return FakeContent::create('folder', $extra + [
            'short_name' => ['value' => 'Company'],
            'short_description' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<p>Who we are.</p>']],
        ], ['name' => 'About us', 'id' => 5]);
    }

    /**
     * @param list<string> $types content type identifier of each hit
     */
    private static function results(array $types): object
    {
        $hits = [];
        foreach ($types as $i => $type) {
            $hits[] = (object)['valueObject' => (object)[
                'id' => 100 + $i,
                'contentInfo' => (object)['contentType' => (object)['identifier' => $type]],
            ]];
        }

        return (object)['searchHits' => $hits];
    }

    /**
     * Renders a view with the sub-request stub recording each card reference.
     *
     * @param array<string, mixed> $context
     * @param list<array<string, mixed>> $cards
     */
    private function view(string $template, array $context, array &$cards = [], ?FakeContent $content = null): string
    {
        return $this->render(self::VIEWS . $template . '.html.twig', ['content' => $content ?? self::folder(), 'location' => (object)['id' => 5]] + $context, [
            'render' => static function (array $reference) use (&$cards): string {
                if (!isset($reference['params']['locationId'])) {
                    return ''; // the header renders sub-requests too
                }
                $cards[] = $reference['params'];

                return '<div class="card-stub"></div>';
            },
        ]);
    }

    public function testFolderRendersOneCardPerChild(): void
    {
        $cards = [];
        $html = $this->view('folder', ['children' => self::results(['article', 'article', 'news'])], $cards);

        self::assertSame(3, substr_count($html, 'card-stub'));
        self::assertSame([100, 101, 102], array_column($cards, 'locationId'));
        self::assertSame(['card'], array_unique(array_column($cards, 'viewType')));
        self::assertStringContainsString('heading.inThisSection', $html);
        self::assertStringContainsString('eyebrow.explore', $html);
        self::assertStringContainsString('count.items', $html);
        self::assertMatchesRegularExpression('#<h1 class="listing-header__title">\s*About us\s*</h1>#', $html);
        self::assertMatchesRegularExpression('#listing-header__eyebrow">\s*Company\s*</p>#', $html, 'short_name is the kicker');
        self::assertStringContainsString('<div class="prose prose-lead listing-header__lead"><p>Who we are.</p></div>', $html);
        self::assertStringContainsString('<p>Who we are.</p>', $html);
        self::assertStringContainsString('--reveal-delay: 120ms', $html, 'grid items are staggered');
    }

    public function testFolderWithoutAShortNameHasTheSectionKicker(): void
    {
        $html = $this->view('folder', ['children' => self::results(['article'])], content: self::folder(['short_name' => ['value' => '']]));
        self::assertMatchesRegularExpression('#listing-header__eyebrow">\s*eyebrow\.section\s*</p>#', $html);

        $html = $this->view('stores', ['stores' => self::results(['store'])], content: self::folder(['short_name' => ['value' => '']]));
        self::assertMatchesRegularExpression('#listing-header__eyebrow">\s*eyebrow\.section\s*</p>#', $html);

        // The headless app shows Our team with its generic FolderView too.
        $html = $this->view('leadership', ['children' => self::results(['person'])], content: self::folder(['short_name' => ['value' => '']]));
        self::assertMatchesRegularExpression('#listing-header__eyebrow">\s*eyebrow\.section\s*</p>#', $html);
    }

    public function testFolderOfPeopleReadsAsATeam(): void
    {
        $html = $this->view('folder', ['children' => self::results(['person', 'person'])]);

        self::assertStringContainsString('heading.meetTeam', $html);
        self::assertStringContainsString('eyebrow.people', $html);
        self::assertStringNotContainsString('heading.inThisSection', $html);
    }

    public function testFolderOfMixedContentIsNotATeam(): void
    {
        $html = $this->view('folder', ['children' => self::results(['person', 'article'])]);

        self::assertStringContainsString('heading.inThisSection', $html);
    }

    public function testEmptyFolderShowsTheEmptyState(): void
    {
        $html = $this->view('folder', ['children' => self::results([])]);

        self::assertStringContainsString('empty-state', $html);
        self::assertStringContainsString('empty.section', $html);
        self::assertStringNotContainsString('listing-grid', $html);
        self::assertStringNotContainsString('count.items', $html, 'no count for nothing');
    }

    public function testFolderWithoutAnImageOrDescriptionHasNoDescriptionBand(): void
    {
        $html = $this->view('folder', ['children' => self::results(['article'])]);

        self::assertStringNotContainsString('listing-description', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testFolderDescriptionIsFullWidthWithoutAnImage(): void
    {
        $content = self::folder(['description' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<p>Long text.</p>']]]);
        $html = $this->view('folder', ['children' => self::results(['article'])], content: $content);

        self::assertStringContainsString('listing-description__column', $html);
        self::assertStringNotContainsString('listing-description__split', $html);
        self::assertStringContainsString('<p>Long text.</p>', $html);
    }

    public function testFolderDescriptionSitsBesideTheImage(): void
    {
        $content = self::folder([
            'description' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<p>Long text.</p>']],
            'image' => ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 'img']],
        ]);
        $html = $this->view('folder', ['children' => self::results(['article'])], content: $content);

        self::assertStringContainsString('listing-description__split', $html);
        self::assertStringContainsString('src="/img/image/helse_hero"', $html);
    }

    public function testFolderKickerFallsBackToTheSectionEyebrowWhenItRepeatsTheName(): void
    {
        $html = $this->view('folder', ['children' => self::results(['article'])], content: self::folder(['short_name' => ['value' => 'About us']]));

        // Headless FolderView: `kicker && kicker !== title ? kicker : t("eyebrow.section")`.
        self::assertMatchesRegularExpression('#listing-header__eyebrow">\s*eyebrow\.section\s*</p>#', $html);
    }

    public function testFolderWithoutTheQueryResultShowsTheEmptyState(): void
    {
        $html = $this->view('folder', []);

        self::assertStringContainsString('empty.section', $html);
    }

    /**
     * Search hits of job post Locations, each carrying its content as Location::getContent() does.
     *
     * @param list<FakeContent|null> $jobs null: a hit without its content
     */
    private static function jobHits(array $jobs): object
    {
        $hits = [];
        foreach ($jobs as $i => $job) {
            $hits[] = (object)['valueObject' => (object)(['id' => 100 + $i, 'contentInfo' => (object)['name' => 'Role ' . $i]] + ($job ? ['content' => $job] : []))];
        }

        return (object)['searchHits' => $hits];
    }

    private static function job(string $title, array $extra = []): FakeContent
    {
        return FakeContent::create('job_post', $extra + ['short_title' => ['value' => $title]], ['name' => $title . ' (full)']);
    }

    public function testCareersListsEveryRoleOnTheJobBoardAndTheFirstFourOnTheHeroBoard(): void
    {
        $jobs = [
            self::job('Data Scientist', ['location' => ['type' => 'ibexa_country', 'value' => (object)['countries' => ['US' => ['Alpha2' => 'US']]]]]),
            self::job('Senior Scientist'),
            self::job('Accountant'),
            self::job('Nurse'),
            self::job('Chemist'),
        ];
        $cards = [];
        $html = $this->view('careers', ['jobPosts' => self::jobHits($jobs)], $cards, FakeContent::create('folder', [], ['name' => 'Careers']));

        self::assertSame([], $cards, 'the roles are rows, not card sub-requests');
        self::assertStringContainsString('<h1 class="careers-hero__title">Careers</h1>', $html);
        self::assertStringContainsString('careers.openRoles', $html);
        self::assertStringContainsString('id="job-offers"', $html);
        self::assertSame(5, substr_count($html, 'class="job-row"'));
        self::assertSame(4, substr_count($html, 'class="careers-board__role"'));
        self::assertStringContainsString('<a class="job-row__link" href="/location/100">Data Scientist</a>', $html);
        self::assertStringContainsString('United States', $html);
        self::assertStringContainsString('<span class="job-row__index" aria-hidden="true">05</span>', $html);
        self::assertStringNotContainsString('Chemist</span>', $html, 'the fifth role is not on the hero board');
        self::assertStringContainsString('href="#job-offers"', $html);
    }

    public function testCareersListsAHitWithoutItsContentByName(): void
    {
        $html = $this->view('careers', ['jobPosts' => self::jobHits([null])]);

        self::assertStringContainsString('<a class="job-row__link" href="/location/100">Role 0</a>', $html);
        self::assertStringNotContainsString('job-row__place', $html);
        self::assertStringNotContainsString('job-row__snippet', $html);
    }

    public function testCareersDropsTheEditorsSpacerParagraphs(): void
    {
        $folder = FakeContent::create('folder', [
            'description' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<h2 style="text-align:center;">Join us</h2><p style="text-align:center;">&nbsp;</p><p>Benefits.</p><p>&nbsp;</p>']],
        ], ['name' => 'Careers']);
        $html = $this->view('careers', ['jobPosts' => self::jobHits([])], content: $folder);

        self::assertStringContainsString('<div class="prose careers-intro__text"><h2 style="text-align:center;">Join us</h2><p>Benefits.</p></div>', $html);
    }

    public function testCareersEmptyState(): void
    {
        $html = $this->view('careers', ['jobPosts' => self::results([])]);

        self::assertStringContainsString('empty.careers', $html);
        self::assertStringContainsString('eyebrow.careers', $html);
        self::assertStringNotContainsString('careers-board', $html);
        self::assertStringNotContainsString('careers.openRoles', $html);
    }

    public function testStoresReadsStores(): void
    {
        $cards = [];
        $html = $this->view('stores', ['stores' => self::results(['store', 'store', 'store'])], $cards);

        self::assertCount(3, $cards);
        self::assertStringContainsString('heading.inThisSection', $html);
        self::assertStringContainsString('empty.stores', $this->view('stores', ['stores' => self::results([])]));
    }

    public function testLeadershipReadsChildrenAsPeople(): void
    {
        $cards = [];
        $html = $this->view('leadership', ['children' => self::results(['person', 'person'])], $cards);

        self::assertCount(2, $cards);
        self::assertStringContainsString('heading.meetTeam', $html);
        self::assertStringContainsString('eyebrow.people', $html);
        self::assertStringContainsString('empty.leadership', $this->view('leadership', ['children' => self::results([])]));
    }

    public function testBlogFolderFeaturesTheNewestPostWide(): void
    {
        $cards = [];
        $html = $this->view('blog_folder', ['children' => self::results(['blog_post', 'blog_post', 'blog_post', 'blog_post'])], $cards, FakeContent::create('blog', [], ['name' => 'Stories']));

        $wide = array_filter($cards, static fn (array $c): bool => ($c['params']['variant'] ?? null) === 'wide');
        self::assertCount(1, $wide);
        self::assertSame(100, array_values($wide)[0]['locationId']);
        // wide + the mobile duplicate of the first post + the three posts of the grid
        self::assertCount(5, $cards);
        self::assertSame([100, 100, 101, 102, 103], array_column($cards, 'locationId'));
        self::assertStringContainsString('listing-featured__wide', $html);
        self::assertStringContainsString('listing-featured__compact', $html);
        self::assertSame(3, substr_count($html, 'listing-grid__item'));
        self::assertStringContainsString('count.postsNewest', $html);
        self::assertStringContainsString('eyebrow.blog', $html);
        self::assertStringNotContainsString('section-heading', $html);
    }

    public function testBlogFolderCardsSitOnAPlainBandAndFoldersOnTheMutedOne(): void
    {
        $html = $this->view('blog_folder', ['children' => self::results(['blog_post'])], content: FakeContent::create('blog', [], ['name' => 'Stories']));
        self::assertStringContainsString('class="editorial-band editorial-band--listing editorial-band--plain"', $html);

        $html = $this->view('folder', ['children' => self::results(['article'])]);
        self::assertStringContainsString('class="editorial-band editorial-band--listing"', $html);
    }

    public function testBlogFolderWithOnePostHasNoFeaturedCard(): void
    {
        $cards = [];
        $html = $this->view('blog_folder', ['children' => self::results(['blog_post'])], $cards);

        self::assertCount(1, $cards);
        self::assertStringNotContainsString('listing-featured', $html);
        self::assertSame(1, substr_count($html, 'listing-grid__item'));
    }

    public function testBlogFolderEmptyState(): void
    {
        $html = $this->view('blog_folder', ['children' => self::results([])]);

        self::assertStringContainsString('empty.blogPosts', $html);
        self::assertStringNotContainsString('count.postsNewest', $html);
    }

    public function testLandingPageRendersThePageField(): void
    {
        $content = FakeContent::create('landing_page', [
            'page' => ['type' => 'ibexa_landing_page', 'value' => (object)['x' => 1], 'html' => '<div class="zones"></div>', 'empty' => false],
        ], ['name' => 'Spring campaign']);
        $html = $this->view('landing_page', [], content: $content);

        self::assertMatchesRegularExpression('#<h1 class="sr-only">\s*Spring campaign\s*</h1>#', $html);
        self::assertStringContainsString('<div class="zones"></div>', $html);
        self::assertStringNotContainsString('landing.emptyLead', $html);
    }

    public function testLandingPageWithAnEmptyPageShowsTheLeadAndALink(): void
    {
        $content = FakeContent::create('landing_page', ['page' => ['type' => 'ibexa_landing_page', 'empty' => true]], ['name' => 'Spring campaign']);
        $html = $this->view('landing_page', [], content: $content);

        self::assertStringContainsString('landing.emptyLead', $html);
        self::assertStringContainsString('landing.explore', $html);
        self::assertStringContainsString('href="/location/2"', $html);
        self::assertStringContainsString('sr-only', $html);
    }

    public function testNoLayoutRendersTheContentBlockOnly(): void
    {
        $html = $this->render(self::VIEWS . 'folder.html.twig', ['content' => self::folder(), 'children' => self::results([]), 'no_layout' => true, 'view_base_layout' => 'frag.html.twig'], [], ['frag.html.twig' => '[{% block content %}{% endblock %}]']);

        self::assertStringStartsWith('[', trim($html));
        self::assertStringNotContainsString('<html', $html);
        self::assertStringContainsString('listing-header', $html);
    }

    public function testLandingPageExploreLinkFallsBackToTheSiteaccessHomeWithoutARootLocation(): void
    {
        $content = FakeContent::create('landing_page', ['page' => ['type' => 'ibexa_landing_page', 'empty' => true]], ['name' => 'Spring campaign']);
        $html = $this->render(self::VIEWS . 'landing_page.html.twig', ['content' => $content, 'location' => (object)['id' => 5]], [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
            'prototype_render_breadcrumbs' => static fn (): string => '',
        ]);

        self::assertMatchesRegularExpression('#<a class="btn btn--md btn--secondary" href="/en/">landing\\.explore</a>#', $html);
        self::assertDoesNotMatchRegularExpression('#href=""#', $html);
    }
}
