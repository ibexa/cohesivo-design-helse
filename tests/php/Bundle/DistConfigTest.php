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
    private const array REQUIRED_KEYS = ['full', 'line', 'text_linked', 'embed', 'embed-inline', 'asset_image', 'content_query_field'];

    /** Rendered only in places Helse does not style (a link, an image asset) or by another bundle: core's values stay. */
    private const array CORE_VALUED = ['text_linked', 'asset_image', 'content_query_field'];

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
     * The blocks and the layout whose `@Ibexa...` default template Helse replaces: block type => template. Eight live in
     * `blocks/`, `personalized` (ibexa/personalization) in its own folder.
     */
    private const array BLOCK_REPOINTS = [
        'banner' => '@ibexadesign/blocks/banner.html.twig',
        'contentlist' => '@ibexadesign/blocks/contentlist.html.twig',
        'embed' => '@ibexadesign/blocks/embed.html.twig',
        'gallery' => '@ibexadesign/blocks/gallery.html.twig',
        'richtext' => '@ibexadesign/blocks/richtext.html.twig',
        'rss' => '@ibexadesign/blocks/rss.html.twig',
        'tag' => '@ibexadesign/blocks/tag.html.twig',
        'video' => '@ibexadesign/blocks/video.html.twig',
        'form' => '@ibexadesign/blocks/form.html.twig',
        'personalized' => '@ibexadesign/personalization/page_builder/blocks/personalized.html.twig',
    ];

    public function testPageBuilderRepointsTheBundleBlocksAndTheDefaultLayout(): void
    {
        $page = self::config()['ibexa_fieldtype_page'];

        self::assertSame(['default'], array_keys($page['layouts']));
        self::assertSame('@ibexadesign/layouts/default.html.twig', $page['layouts']['default']['template']);
        self::assertEqualsCanonicalizing(array_keys(self::BLOCK_REPOINTS), array_keys($page['blocks']));
        foreach (self::BLOCK_REPOINTS as $type => $template) {
            self::assertSame(['default'], array_keys($page['blocks'][$type]['views']), $type);
            self::assertSame($template, $page['blocks'][$type]['views']['default']['template'], $type);
        }
    }

    /**
     * Every template a repoint names is shipped, so a repoint never sends a page to the fallback placeholder.
     */
    public function testEveryRepointedPageBuilderTemplateIsShipped(): void
    {
        $page = self::config()['ibexa_fieldtype_page'];
        $templates = [$page['layouts']['default']['template']];
        foreach ($page['blocks'] as $block) {
            $templates[] = $block['views']['default']['template'];
        }
        $themes = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/';

        self::assertCount(1 + count(self::BLOCK_REPOINTS), $templates);
        foreach ($templates as $template) {
            self::assertFileExists($themes . substr($template, strlen('@ibexadesign/')), $template);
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

    public function testUserSettingsPathsAreHelsesAtTheDefaultScope(): void
    {
        // Plain parameters: `user_settings` is not a semantic siteaccess key, so `ibexa.system` rejects it. The default
        // scope, because the storefront group's list and the form view's default rule must keep working (see the file).
        $parameters = self::config()['parameters'];

        self::assertSame('@@ibexadesign/user/settings/list.html.twig', $parameters['ibexa.site_access.config.default.user_settings.templates.list']);
        self::assertSame('@@ibexadesign/user/settings/update.html.twig', $parameters['ibexa.site_access.config.default.user_settings.templates.update']);
        $themes = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/';
        foreach (['list', 'update'] as $page) {
            $path = $parameters['ibexa.site_access.config.default.user_settings.templates.' . $page];
            self::assertFileExists($themes . substr($path, strlen('@@ibexadesign/')), $page);
        }
        self::assertArrayNotHasKey('user_settings', self::config()['ibexa']['system']['site_group']);
        self::assertArrayNotHasKey('user_settings_update_view', self::config()['ibexa']['system']['site_group']);
    }

    public function testTheForgotPasswordMailIsHelsesAtTheDefaultScope(): void
    {
        $parameters = self::config()['parameters'];
        $path = $parameters['ibexa.site_access.config.default.user_forgot_password.templates.mail'] ?? null;

        self::assertSame('@@ibexadesign/user/forgot_password/mail.html.twig', $path);
        self::assertFileExists(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/' . substr($path, strlen('@@ibexadesign/')));
        self::assertArrayNotHasKey('user_forgot_password', self::config()['ibexa']['system']['site_group'], 'a group value would shadow nothing and hide the default');
    }
}
