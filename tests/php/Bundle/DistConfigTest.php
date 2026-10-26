<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Bundle;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The shipped config/dist/design_helse.yaml: `content_view_defaults` must send every view type to a Helse template.
 */
final class DistConfigTest extends TestCase
{
    /** Core's `content_view_defaults` keys, plus `content_query_field` which ibexa/fieldtype-query injects. */
    private const REQUIRED_KEYS = ['full', 'line', 'text_linked', 'embed', 'embed-inline', 'asset_image', 'content_query_field'];

    /** Rendered only in places Helse does not style (a link, an image asset) or by another bundle: core's values stay. */
    private const CORE_VALUED = ['text_linked', 'asset_image', 'content_query_field'];

    /**
     * @return array<string, mixed>
     */
    private static function config(): array
    {
        return Yaml::parseFile(dirname(__DIR__, 3) . '/src/bundle/Resources/config/dist/design_helse.yaml');
    }

    /**
     * @return array<string, array<string, array{template: string, match: mixed}>>
     */
    private static function defaults(): array
    {
        return self::config()['parameters']['ibexa.site_access.config.site_group.content_view_defaults'];
    }

    public function testContentViewDefaultsKeepEveryCoreKey(): void
    {
        self::assertEqualsCanonicalizing(self::REQUIRED_KEYS, array_keys(self::defaults()));
    }

    public function testEveryDefaultTemplateIsHelsesExceptTheCoreValuedOnes(): void
    {
        foreach (self::defaults() as $viewType => $entries) {
            foreach ($entries as $name => $entry) {
                if (in_array($viewType, self::CORE_VALUED, true)) {
                    self::assertStringNotContainsString('@@ibexadesign/', $entry['template'], "$viewType.$name keeps core's value");
                    continue;
                }
                self::assertStringStartsWith('@@ibexadesign/', $entry['template'], "$viewType.$name");
            }
        }
    }

    public function testFullAndLineDefaultsAreHelses(): void
    {
        $defaults = self::defaults();

        self::assertSame('@@ibexadesign/full/default.html.twig', $defaults['full']['default']['template']);
        self::assertSame('@@ibexadesign/line/default.html.twig', $defaults['line']['default']['template']);
    }

    public function testContentViewEntriesFillTheGapsInThePrototypeConfig(): void
    {
        $views = self::config()['ibexa']['system']['site_group']['content_view'];

        self::assertSame('@ibexadesign/full/faq_topic.html.twig', $views['full']['helse_faq_topic']['template']);
        self::assertSame(['faq_topic'], $views['full']['helse_faq_topic']['match']['Identifier\ContentType']);
        self::assertSame('@ibexadesign/widget/store.html.twig', $views['widget']['helse_store']['template']);
        self::assertSame(['store'], $views['widget']['helse_store']['match']['Identifier\ContentType']);
        self::assertSame('@ibexadesign/widget/pdf.html.twig', $views['widget']['helse_pdf']['template']);
        self::assertSame(['pdf'], $views['widget']['helse_pdf']['match']['Identifier\ContentType']);
        // Ahead of prototype-design-base's match-all card.default, which shadows the prototype news/person cards.
        self::assertSame('@ibexadesign/card/news.html.twig', $views['card']['helse_news']['template']);
        self::assertSame(['news'], $views['card']['helse_news']['match']['Identifier\ContentType']);
        self::assertSame('@ibexadesign/card/person.html.twig', $views['card']['helse_person']['template']);
        self::assertSame(['person'], $views['card']['helse_person']['match']['Identifier\ContentType']);
    }

    /**
     * Helse templates the Page Builder repoints name that are not shipped yet, one per line. Each task that ships one
     * removes its line; Task 11 asserts the list is empty. Until then the fallback loader draws the placeholder.
     */
    private const PENDING = [
        'layouts/default.html.twig',
        'blocks/banner.html.twig',
        'blocks/contentlist.html.twig',
        'blocks/embed.html.twig',
        'blocks/gallery.html.twig',
        'blocks/richtext.html.twig',
        'blocks/rss.html.twig',
        'blocks/tag.html.twig',
        'blocks/video.html.twig',
        'blocks/form.html.twig',
    ];

    /** The nine bundle blocks and the layout whose `@Ibexa...` default template Helse replaces. */
    private const BLOCK_REPOINTS = ['banner', 'contentlist', 'embed', 'gallery', 'richtext', 'rss', 'tag', 'video', 'form'];

    public function testPageBuilderRepointsTheBundleBlocksAndTheDefaultLayout(): void
    {
        $page = self::config()['ibexa_fieldtype_page'];

        self::assertSame(['default'], array_keys($page['layouts']));
        self::assertSame('@ibexadesign/layouts/default.html.twig', $page['layouts']['default']['template']);
        self::assertEqualsCanonicalizing(self::BLOCK_REPOINTS, array_keys($page['blocks']));
        foreach (self::BLOCK_REPOINTS as $type) {
            self::assertSame(['default'], array_keys($page['blocks'][$type]['views']), $type);
            self::assertSame('@ibexadesign/blocks/' . $type . '.html.twig', $page['blocks'][$type]['views']['default']['template'], $type);
        }
    }

    public function testEveryRepointedPageBuilderTemplateIsShippedOrListedAsPending(): void
    {
        $page = self::config()['ibexa_fieldtype_page'];
        $templates = [$page['layouts']['default']['template']];
        foreach ($page['blocks'] as $block) {
            $templates[] = $block['views']['default']['template'];
        }
        $themes = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/';

        foreach ($templates as $template) {
            $path = substr($template, strlen('@ibexadesign/'));
            self::assertTrue(
                is_file($themes . $path) xor in_array($path, self::PENDING, true),
                $path . (is_file($themes . $path) ? ' is shipped: remove it from PENDING' : ' is not shipped: list it in PENDING')
            );
        }
        // A pending entry that no repoint names is a typo, not a promise.
        foreach (self::PENDING as $path) {
            self::assertContains('@ibexadesign/' . $path, $templates, $path);
        }
    }

    public function testEveryContentViewTemplateIsShippedByHelse(): void
    {
        $views = self::config()['ibexa']['system']['site_group']['content_view'];
        $themes = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/';

        foreach ($views as $viewType => $entries) {
            foreach ($entries as $name => $entry) {
                self::assertFileExists($themes . substr($entry['template'], strlen('@ibexadesign/')), "$viewType.$name");
            }
        }
    }
}
