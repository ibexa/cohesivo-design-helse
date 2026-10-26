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
 * The entity full views: person, job_post and store.
 */
final class EntityViewsTest extends TemplateTestCase
{
    private const VIEWS = '@ibexadesign/full/';

    private static function richtext(string $html): array
    {
        return ['type' => 'ibexa_richtext', 'value' => (object)['xml' => $html]];
    }

    private static function person(array $extra = []): FakeContent
    {
        return FakeContent::create('person', $extra + [
            'first_name' => ['value' => 'Theodore'],
            'last_name' => ['value' => 'Olson'],
            'position' => ['value' => 'Head of Research'],
            'email' => ['type' => 'ibexa_email', 'value' => 'Theo.Olson@helse.test'],
            'telephone' => ['value' => '+47 123 45 678'],
            'bio' => self::richtext('<p>Theodore leads research.</p>'),
        ], ['name' => 'Theodore Olson', 'id' => 10]);
    }

    private static function jobPost(array $extra = []): FakeContent
    {
        return FakeContent::create('job_post', $extra + [
            'title' => ['value' => 'Data Scientist'],
            'short_title' => ['value' => ''],
            'offer_id' => ['value' => 'DS-7'],
            'posted_on' => ['type' => 'ibexa_datetime', 'value' => (object)['value' => new \DateTimeImmutable('2026-03-04')]],
            'location' => ['type' => 'ibexa_country', 'value' => (object)['countries' => ['NO' => ['Alpha2' => 'NO'], 'SE' => ['Alpha2' => 'SE']]]],
            'type' => ['type' => 'ibexa_selection', 'value' => (object)['selection' => [0]]],
            'category' => ['type' => 'ibexa_selection', 'value' => (object)['selection' => [1]]],
            'description' => self::richtext('<p>Model things.</p>'),
        ], ['name' => 'Data Scientist', 'id' => 10, 'fieldSettings' => [
            'type' => ['options' => ['Remote', 'Half-remote', 'Office']],
            'category' => ['options' => ['Marketing', 'R&D', 'Management']],
        ]]);
    }

    private static function store(array $extra = []): FakeContent
    {
        return FakeContent::create('store', $extra + [
            'name' => ['value' => 'Helse Paris'],
            'address' => ['value' => '1 Rue de Rivoli'],
            'zip' => ['value' => '75001'],
            'city' => ['value' => 'Paris'],
            'country' => ['type' => 'ibexa_country', 'value' => (object)['countries' => ['FR' => ['Alpha2' => 'FR']]]],
            'phone' => ['value' => '+33 1 23 45'],
            'email' => ['type' => 'ibexa_email', 'value' => 'paris@helse.test'],
            'description' => self::richtext('<p>Visit us.</p>'),
            'map' => ['type' => 'ibexa_gmap_location', 'value' => (object)['latitude' => 48.86, 'longitude' => 2.34], 'html' => '<figure class="field-map"></figure>'],
            'image' => ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 'img']],
            'consultants' => ['type' => 'ibexa_integer', 'value' => 12],
            'products' => ['type' => 'ibexa_integer', 'value' => 120],
            'b2b_coordinators' => ['type' => 'ibexa_integer', 'value' => 3],
        ], ['name' => 'Helse Paris', 'id' => 10]);
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions
     */
    private function view(string $template, FakeContent $content, array $context = [], array $functions = []): string
    {
        return $this->render(self::VIEWS . $template . '.html.twig', $context + ['content' => $content, 'location' => (object)['id' => 42]], $functions);
    }

    // person

    public function testPersonShowsNamePositionAndLead(): void
    {
        $html = $this->view('person', self::person());

        self::assertMatchesRegularExpression('#<h1 class="person-hero__name">\s*Theodore Olson\s*</h1>#', $html);
        self::assertStringContainsString('Head of Research', $html);
        self::assertMatchesRegularExpression('#<p class="prose-lead person-hero__lead">Theodore leads research\.</p>#', $html);
        self::assertStringContainsString('<div class="prose person-bio__prose prose--centred"><p>Theodore leads research.</p></div>', $html);
        self::assertStringContainsString('eyebrow.team', $html);
    }

    public function testPersonPhoneLinkStripsSpaces(): void
    {
        $html = $this->view('person', self::person());

        self::assertStringContainsString('href="tel:+4712345678"', $html);
        self::assertStringContainsString('>+47 123 45 678<', $html, 'the text keeps its spaces');
        self::assertStringContainsString('href="mailto:Theo.Olson@helse.test"', $html);
    }

    public function testPersonPortraitUsesThePortraitVariation(): void
    {
        $html = $this->view('person', self::person(['image' => ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 'img']]]));

        self::assertStringContainsString('src="/img/image/helse_portrait"', $html);
        self::assertStringNotContainsString('image-placeholder', $html);
    }

    public function testPersonWithoutAnImageShowsThePlaceholder(): void
    {
        $html = $this->view('person', self::person());

        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('image-placeholder', $html);
        self::assertStringContainsString('person-hero__portrait', $html);
    }

    public function testPersonWithAnUnavailableImageShowsThePlaceholder(): void
    {
        $html = $this->view('person', self::person(['image' => ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 'gone']]]), [], ['helse_image_value' => static fn (): ?object => null]);

        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('image-placeholder', $html);
    }

    public function testPersonWithOnlyANameHasNoOptionalParts(): void
    {
        $html = $this->view('person', FakeContent::create('person', ['last_name' => ['value' => 'Olson']], ['name' => 'Olson']), [], [
            'helse_sibling_locations' => static fn (): array => [],
        ]);

        self::assertStringContainsString('Olson', $html);
        foreach (['person-hero__position', 'contact-pills', 'mailto:', 'tel:', 'person-hero__lead', 'person-bio', 'person-others', 'editorial__tags', '<img'] as $absent) {
            self::assertStringNotContainsString($absent, $html, $absent);
        }
        self::assertSame(0, preg_match('#<p[^>]*>\s*</p>#', $html), 'empty <p>');
    }

    public function testPersonFallsBackToTheContentNameWithoutNameFields(): void
    {
        $html = $this->view('person', FakeContent::create('person', [], ['name' => 'Anon']), [], ['helse_sibling_locations' => static fn (): array => []]);

        self::assertMatchesRegularExpression('#person-hero__name">\s*Anon\s*</h1>#', $html);
    }

    public function testPersonShowsTheSiblingsAsCardsWithoutRenderingSelf(): void
    {
        $calls = [];
        $asked = null;
        $html = $this->view('person', self::person(), [], [
            'helse_sibling_locations' => static function (object $location, string $type, int $limit) use (&$asked): array {
                $asked = [$location->id, $type, $limit];

                return [(object)['id' => 51], (object)['id' => 52]];
            },
            'render' => static function (array $reference) use (&$calls): string {
                if (!isset($reference['params']['locationId'])) {
                    return '';
                }
                $calls[] = [$reference['params']['locationId'], $reference['params']['viewType']];

                return '<div class="card-stub"></div>';
            },
        ]);

        self::assertSame([42, 'person', 3], $asked);
        self::assertSame([[51, 'card'], [52, 'card']], $calls);
        self::assertStringContainsString('heading.otherTeamMembers', $html);
        self::assertSame(2, substr_count($html, 'card-stub'));
    }

    public function testPersonWithoutSiblingsHasNoOthersBand(): void
    {
        $html = $this->view('person', self::person(), [], ['helse_sibling_locations' => static fn (): array => []]);

        self::assertStringNotContainsString('heading.otherTeamMembers', $html);
        self::assertStringNotContainsString('person-others', $html);
    }

    public function testPersonWithoutALocationAsksForNoSiblings(): void
    {
        $html = $this->view('person', self::person(), ['location' => null], [
            'helse_sibling_locations' => static fn (): array => throw new \LogicException('no location, no query'),
        ]);

        self::assertStringNotContainsString('person-others', $html);
    }

    // job_post

    public function testJobPostMetaRowHasCountriesLabelsDateAndReference(): void
    {
        $html = $this->view('job_post', self::jobPost());

        self::assertMatchesRegularExpression('#meta-row__item">\s*Norway, Sweden\s*</span>#', $html);
        self::assertStringContainsString('Remote', $html);
        self::assertStringContainsString('R&amp;D', $html, 'selection value [1] reads the field definition label, escaped once');
        self::assertStringNotContainsString('R&amp;amp;D', $html);
        self::assertStringContainsString('card.postedPrefix', $html);
        self::assertStringContainsString('job.refPrefix', $html);
        self::assertMatchesRegularExpression('#editorial-hero__title">\s*Data Scientist\s*</h1>#', $html);
        self::assertStringContainsString('Model things.', $html);
    }

    public function testJobPostUsesTheCompactHeroAndBodySpacing(): void
    {
        $html = $this->view('job_post', self::jobPost());

        self::assertStringContainsString('class="editorial-hero editorial-hero--compact"', $html);
        self::assertStringContainsString('class="editorial__body editorial__body--compact reveal"', $html);
    }

    public function testJobPostPrefersTheShortTitle(): void
    {
        $html = $this->view('job_post', self::jobPost(['short_title' => ['value' => 'DS']]));

        self::assertMatchesRegularExpression('#editorial-hero__title">\s*DS\s*</h1>#', $html);
    }

    public function testJobPostSelectionLeavesOutAnIndexWithoutALabel(): void
    {
        $content = FakeContent::create('job_post', [
            'title' => ['value' => 'Data'],
            'category' => ['type' => 'ibexa_selection', 'value' => (object)['selection' => [1, 7]]],
        ], ['name' => 'Data', 'fieldSettings' => ['category' => ['options' => ['A', 'B'], 'multilingualOptions' => ['eng-GB' => ['A', 'B']]]]]);
        $html = $this->view('job_post', $content);

        self::assertMatchesRegularExpression('#meta-row__item">\s*B\s*</span>#', $html);
        self::assertStringNotContainsString('>7<', $html, 'an index without a label is left out');
    }

    public function testJobPostApplyButtonMailsTheProjectEmail(): void
    {
        $html = $this->view('job_post', self::jobPost(), [], [
            'helse_project_information' => static fn (): array => ['email' => 'jobs@helse.test', 'legal' => []],
            'prototype_get_path_by_location_remote_id' => static fn (string $remoteId): string => '/en/careers#' . $remoteId,
        ]);

        self::assertStringContainsString('href="mailto:jobs@helse.test?subject=job.emailSubject"', $html);
        self::assertStringContainsString('job.applyButton', $html);
        self::assertStringContainsString('href="/en/careers#location__careers"', $html);
        self::assertStringContainsString('job.viewAllRoles', $html);
    }

    public function testJobPostWithoutProjectEmailHasNoApplyButtonButKeepsViewAll(): void
    {
        $html = $this->view('job_post', self::jobPost(), [], [
            'prototype_get_path_by_location_remote_id' => static fn (): string => '/en/careers',
        ]);

        self::assertStringNotContainsString('mailto:', $html);
        self::assertStringNotContainsString('job.applyButton', $html);
        self::assertStringContainsString('href="/en/careers"', $html);
        self::assertStringContainsString('job.ctaHeading', $html);
    }

    public function testJobPostWithNeitherButtonHasNoApplyBand(): void
    {
        $html = $this->view('job_post', self::jobPost());

        self::assertStringNotContainsString('job-apply', $html);
        self::assertStringNotContainsString('job.ctaHeading', $html);
    }

    public function testJobPostWithOnlyATitleHasNoOptionalParts(): void
    {
        $html = $this->view('job_post', FakeContent::create('job_post', ['title' => ['value' => 'Bare']], ['name' => 'Bare']));

        self::assertStringContainsString('Bare', $html);
        foreach (['meta-row', 'editorial__body', 'job-apply', 'editorial-band', 'class="prose'] as $absent) {
            self::assertStringNotContainsString($absent, $html, $absent);
        }
        self::assertSame(0, preg_match('#<p[^>]*>\s*</p>#', $html), 'empty <p>');
    }

    public function testJobPostRelatedJobsShowOnlyVisibleTargetsAsCards(): void
    {
        $calls = [];
        $related = ['type' => 'ibexa_object_relation_list', 'value' => (object)['destinationContentIds' => [21, 22, 23]]];
        $html = $this->view('job_post', self::jobPost(['related_jobs' => $related]), [], [
            'helse_visible_content_ids' => static fn (iterable $ids): array => array_values(array_diff($ids, [22])),
            'render' => static function (array $reference) use (&$calls): string {
                if (!isset($reference['params']['contentId'])) {
                    return '';
                }
                $calls[] = $reference['params']['contentId'];

                return '<div class="card-stub"></div>';
            },
        ]);

        self::assertSame([21, 23], $calls, 'the hidden target is dropped');
        self::assertStringContainsString('eyebrow.relatedRoles', $html);
    }

    public function testJobPostRelatedJobsWithNoVisibleTargetLeaveNoBand(): void
    {
        $related = ['type' => 'ibexa_object_relation_list', 'value' => (object)['destinationContentIds' => [22]]];
        $html = $this->view('job_post', self::jobPost(['related_jobs' => $related]), [], [
            'helse_visible_content_ids' => static fn (): array => [],
        ]);

        self::assertStringNotContainsString('eyebrow.relatedRoles', $html);
        self::assertStringNotContainsString('editorial-band', $html);
    }

    // store

    public function testStoreShowsNameAddressAndContactButtons(): void
    {
        $html = $this->view('store', self::store());

        self::assertMatchesRegularExpression('#store-hero__name">\s*Helse Paris\s*</h1>#', $html);
        self::assertMatchesRegularExpression('#<address class="store-hero__address">\s*<span class="store-hero__line">1 Rue de Rivoli</span><span class="store-hero__line">75001 Paris, France</span>\s*</address>#', $html);
        self::assertStringContainsString('href="tel:+3312345"', $html);
        self::assertStringContainsString('href="mailto:paris@helse.test"', $html);
        self::assertStringContainsString('<p>Visit us.</p>', $html);
    }

    public function testStoreStatsShowPlusSuffixAndHideZero(): void
    {
        $html = $this->view('store', self::store(['consultants' => ['type' => 'ibexa_integer', 'value' => 0, 'empty' => false]]));

        self::assertMatchesRegularExpression('#store-stats__value">120\+</p>#', $html);
        self::assertMatchesRegularExpression('#store-stats__value">3</p>#', $html);
        self::assertStringNotContainsString('store.consultants', $html);
        self::assertStringContainsString('store.products', $html);
        self::assertStringContainsString('store.b2bCoordinators', $html);
    }

    public function testStoreWithAllStatsZeroHasNoStatsBand(): void
    {
        $zero = ['type' => 'ibexa_integer', 'value' => 0, 'empty' => false];
        $html = $this->view('store', self::store(['consultants' => $zero, 'products' => $zero, 'b2b_coordinators' => $zero]));

        self::assertStringNotContainsString('store-stats', $html);
    }

    public function testStoreBandHasImageAndFillMap(): void
    {
        $seen = [];
        $html = $this->view('store', self::store(), [], [
            'ibexa_render_field' => static function (object $content, string $identifier, array $params = []) use (&$seen): string {
                $seen[$identifier] = $params;

                return '<figure class="field-map"></figure>';
            },
        ]);

        self::assertStringContainsString('store-band__grid store-band__grid--split', $html);
        self::assertStringContainsString('src="/img/image/helse_hero"', $html);
        self::assertSame(['parameters' => ['fill' => true]], $seen['map']);
        self::assertStringContainsString('<div class="store-band__slot store-band__map"><figure class="field-map"></figure></div>', $html);
    }

    public function testStoreBandIsMapOnlyWithoutAnImage(): void
    {
        $html = $this->view('store', self::store(['image' => ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 'gone']]]), [], ['helse_image_value' => static fn (): ?object => null]);

        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('store-band__figure', $html);
        self::assertStringNotContainsString('store-band__grid--split', $html);
        self::assertStringContainsString('store-band__map', $html);
    }

    public function testStoreMapWithoutAPositionLeavesNoBand(): void
    {
        $html = $this->view('store', self::store([
            'image' => ['type' => 'ibexa_image_asset', 'value' => null],
            'map' => ['type' => 'ibexa_gmap_location', 'value' => (object)['latitude' => null, 'longitude' => null], 'empty' => false],
        ]));

        self::assertStringNotContainsString('store-band', $html);
    }

    public function testStoreWithOnlyANameHasNoOptionalParts(): void
    {
        $html = $this->view('store', FakeContent::create('store', ['name' => ['value' => 'Helse Oslo']], ['name' => 'Helse Oslo']));

        self::assertStringContainsString('Helse Oslo', $html);
        foreach (['<address', 'store-hero__place', 'contact-pills', 'store-hero__description', 'store-band', 'store-stats', '<img'] as $absent) {
            self::assertStringNotContainsString($absent, $html, $absent);
        }
        self::assertSame(0, preg_match('#<p[^>]*>\s*</p>#', $html), 'empty <p>');
    }

    public function testStoreAddressWithOnlyACityShowsThatLine(): void
    {
        $html = $this->view('store', FakeContent::create('store', ['city' => ['value' => 'Bergen']], ['name' => 'Helse Bergen']));

        self::assertMatchesRegularExpression('#<span class="store-hero__line">Bergen</span>\s*</address>#', $html);
    }

    public function testNoLayoutRendersTheContentBlockOnly(): void
    {
        foreach (['person' => self::person(), 'job_post' => self::jobPost(), 'store' => self::store()] as $view => $content) {
            $html = $this->render(self::VIEWS . $view . '.html.twig', ['content' => $content, 'location' => null, 'no_layout' => true, 'view_base_layout' => 'frag.html.twig'], [], ['frag.html.twig' => '[{% block content %}{% endblock %}]']);

            self::assertStringStartsWith('[', trim($html), $view);
            self::assertStringNotContainsString('<html', $html, $view);
        }
    }
}
