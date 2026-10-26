<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Coverage;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\FieldTypePage\FieldType\Page\Block\Definition\BlockDefinitionFactoryInterface;
use Ibexa\FieldTypePage\Registry\LayoutDefinitionRegistry;

/**
 * Lists every template the configuration of one siteaccess can ask the design to render.
 *
 * A design only has to answer what the configuration asks for, so this is the definition of "complete": view
 * configuration (`content_view` and friends, merged per siteaccess by the config resolver, which is why the
 * siteaccess is explicit), the pagelayouts, Page Builder block views (minus the back-office dashboard blocks) and
 * layouts (global, not siteaccess-aware)
 * and the storefront's siteaccess-aware template settings, plus the field templates, the Helse-owned
 * `content_view_defaults` (the view types no `content_view` rule answers) and every rich text custom tag and style
 * (rendered from their global definitions, see richText()). Templates that are only reached through `include` or
 * `extends` inside other templates are not configuration and are not listed.
 */
final class TemplateReferenceCollector
{
    /** View configurations shaped `<view type>.<match name>.template`. */
    private const array VIEW_PARAMETERS = ['content_view', 'location_view', 'user_settings_update_view'];

    private const array PAGELAYOUT_PARAMETERS = ['pagelayout', 'page_layout'];

    /** Siteaccess-aware single-template settings of the storefront and user bundles. */
    private const array TEMPLATE_PARAMETERS = [
        'security.login_template',
        'user_registration.templates.form',
        'user_change_password.templates.form',
        'user_settings.templates.list',
    ];

    /**
     * Templates of the back-office dashboard blocks and layouts. The dashboard is a Page Builder page too, so its
     * blocks and layouts share the global registries with the site's, but they render only in the admin siteaccess
     * (whose design is not Helse) and Helse must never answer them. On Ibexa 6.0 these are exactly the blocks in the
     * "Dashboard" category (ibexa/dashboard, order-management, product-catalog, personalization, prototype-base) and
     * the `dashboard_*` layouts (`@ibexadesign/dashboard/builder/layouts/…`); the category is a display label and is
     * not always set, so the template prefix is the criterion.
     */
    private const array BACK_OFFICE_TEMPLATE_PREFIXES = [
        '@ibexadesign/dashboard/',
        '@ibexadesign/order_management/dashboard/',
        '@ibexadesign/product_catalog/dashboard/',
        '@ibexadesign/personalization/dashboard/',
        '@ibexadesign/prototype/dashboard/',
    ];

    /** Siteaccess-aware lists of `{template: …}` entries. */
    private const array TEMPLATE_LIST_PARAMETERS = ['product_catalog.assets.templates'];

    public function __construct(
        private readonly ConfigResolverInterface $configResolver,
        private readonly ?BlockDefinitionFactoryInterface $blockDefinitionFactory = null,
        private readonly ?LayoutDefinitionRegistry $layoutDefinitionRegistry = null,
        /** @var array<string, array{template?: mixed}> `ibexa.field_type.richtext.custom_tags`, global */
        private readonly array $richTextCustomTags = [],
        /** @var array<string, array{template?: mixed}> `ibexa.field_type.richtext.custom_styles`, global */
        private readonly array $richTextCustomStyles = [],
    ) {
    }

    /**
     * @return list<TemplateReference>
     */
    public function collect(string $siteAccess): array
    {
        return [
            ...$this->pagelayouts($siteAccess),
            ...$this->views($siteAccess),
            ...$this->templateSettings($siteAccess),
            ...$this->fieldTemplates($siteAccess),
            ...$this->contentViewDefaults($siteAccess),
            ...$this->richText(),
            ...$this->blocks(),
            ...$this->layouts(),
        ];
    }

    /**
     * @return iterable<TemplateReference>
     */
    private function pagelayouts(string $siteAccess): iterable
    {
        foreach (self::PAGELAYOUT_PARAMETERS as $parameter) {
            $template = $this->parameter($parameter, $siteAccess);
            if (is_string($template) && $template !== '') {
                yield new TemplateReference($template, $parameter);
            }
        }
    }

    /**
     * @return iterable<TemplateReference>
     */
    private function views(string $siteAccess): iterable
    {
        foreach (self::VIEW_PARAMETERS as $parameter) {
            $viewTypes = $this->parameter($parameter, $siteAccess);
            if (!is_array($viewTypes)) {
                continue;
            }

            foreach ($viewTypes as $viewType => $matches) {
                foreach (is_array($matches) ? $matches : [] as $matchName => $view) {
                    $source = sprintf('%s.%s.%s', $parameter, $viewType, $matchName);
                    if (is_string($view['template'] ?? null)) {
                        yield new TemplateReference($view['template'], $source);
                    }
                    // Storefront views pass their own pagelayout to the controller instead of using `page_layout`.
                    if (is_string($view['params']['page_layout'] ?? null)) {
                        yield new TemplateReference($view['params']['page_layout'], $source . '.page_layout');
                    }
                }
            }
        }
    }

    /**
     * @return iterable<TemplateReference>
     */
    private function templateSettings(string $siteAccess): iterable
    {
        foreach (self::TEMPLATE_PARAMETERS as $parameter) {
            $template = $this->parameter($parameter, $siteAccess);
            if (is_string($template) && $template !== '') {
                yield new TemplateReference($template, $parameter);
            }
        }

        foreach (self::TEMPLATE_LIST_PARAMETERS as $parameter) {
            $entries = $this->parameter($parameter, $siteAccess);
            foreach (is_array($entries) ? $entries : [] as $key => $entry) {
                if (is_string($entry['template'] ?? null)) {
                    yield new TemplateReference($entry['template'], $parameter . '.' . $key);
                }
            }
        }
    }

    /**
     * @return iterable<TemplateReference>
     */
    private function fieldTemplates(string $siteAccess): iterable
    {
        $entries = $this->parameter('field_templates', $siteAccess);
        foreach (is_array($entries) ? $entries : [] as $index => $entry) {
            if (is_string($entry['template'] ?? null)) {
                yield new TemplateReference($entry['template'], 'field_templates.' . $index);
            }
        }
    }

    /**
     * @return iterable<TemplateReference>
     */
    private function contentViewDefaults(string $siteAccess): iterable
    {
        $viewTypes = $this->parameter('content_view_defaults', $siteAccess);
        foreach (is_array($viewTypes) ? $viewTypes : [] as $viewType => $matches) {
            foreach (is_array($matches) ? $matches : [] as $name => $view) {
                if (is_string($view['template'] ?? null)) {
                    yield new TemplateReference($view['template'], sprintf('content_view_defaults.%s.%s', $viewType, $name));
                }
            }
        }
    }

    /**
     * Every defined custom tag and style, whatever the siteaccess enables. Ibexa's rich text renderer resolves the
     * template from the global definition (`ibexa.field_type.richtext.custom_tags|custom_styles`); the siteaccess
     * list (`fieldtypes.ibexa_richtext.custom_tags`) only fills the editor toolbar. Editors insert tags in the back
     * office, so the site renders tags it does not enable itself (the prototype enables them for `admin_group` only).
     *
     * @return iterable<TemplateReference>
     */
    private function richText(): iterable
    {
        $kinds = [
            'custom_tag' => $this->richTextCustomTags,
            'custom_style' => $this->richTextCustomStyles,
        ];
        foreach ($kinds as $kind => $definitions) {
            foreach ($definitions as $name => $definition) {
                $template = $definition['template'] ?? null;
                if (is_string($template) && $template !== '') {
                    yield new TemplateReference($template, sprintf('richtext.%s.%s', $kind, $name));
                }
            }
        }
    }

    /**
     * @return iterable<TemplateReference>
     */
    private function blocks(): iterable
    {
        if ($this->blockDefinitionFactory === null) {
            return;
        }

        foreach ($this->blockDefinitionFactory->getBlockIdentifiers() as $identifier) {
            foreach ($this->blockDefinitionFactory->getBlockDefinition($identifier)->getViews() as $view => $config) {
                $template = is_array($config) ? ($config['template'] ?? null) : $config;
                if (is_string($template) && $template !== '' && !self::isBackOfficeTemplate($template)) {
                    yield new TemplateReference($template, sprintf('block.%s.%s', $identifier, $view));
                }
            }
        }
    }

    /**
     * @return iterable<TemplateReference>
     */
    private function layouts(): iterable
    {
        if ($this->layoutDefinitionRegistry === null) {
            return;
        }

        foreach ($this->layoutDefinitionRegistry->getLayoutDefinitions() as $id => $layout) {
            if (!self::isBackOfficeTemplate($layout->getTemplate())) {
                yield new TemplateReference($layout->getTemplate(), 'layout.' . $id);
            }
        }
    }

    private static function isBackOfficeTemplate(string $template): bool
    {
        foreach (self::BACK_OFFICE_TEMPLATE_PREFIXES as $prefix) {
            if (str_starts_with($template, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function parameter(string $name, string $siteAccess): mixed
    {
        return $this->configResolver->hasParameter($name, null, $siteAccess)
            ? $this->configResolver->getParameter($name, null, $siteAccess)
            : null;
    }
}
