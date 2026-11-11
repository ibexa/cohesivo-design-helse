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
 * (rendered from their global definitions, see richText()), and, with the storefront installed, the templates that
 * storefront controllers, Twig runtimes and form themes render by name (see storefront()), and, on a `portal` design with
 * the corporate account bundle, the portal pages (see portal()). Templates that are only
 * reached through `include` or `extends` inside other templates are not configuration and are not listed.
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
        'user_registration.templates.confirmation',
        'user_change_password.templates.form',
        'user_change_password.templates.success',
        'user_forgot_password.templates.form',
        'user_forgot_password.templates.mail',
        'user_forgot_password_success.templates.form',
        'user_forgot_password_login.templates.form',
        'user_reset_password.templates.form',
        'user_reset_password.templates.invalid_link',
        'user_reset_password.templates.success',
        'user_settings.templates.list',
        'user_settings.templates.update',
        // A bundle path by design (not themable, admin flow): the check reports these as `library`.
        'user_invitation.templates.form',
        'user_invitation.templates.mail',
    ];

    /**
     * Templates of the back-office dashboard blocks and layouts. The dashboard is a Page Builder page too, so its
     * blocks and layouts share the global registries with the site's, but they render only in the admin siteaccess
     * (whose design is not Helse) and Helse must never answer them. On Cohesivo 6.0 these are exactly the blocks in the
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

    private const string STOREFRONT_BUNDLE = 'IbexaStorefrontBundle';
    private const string SHOPPING_LIST_BUNDLE = 'IbexaShoppingListBundle';
    private const string SHOPPING_LIST_PREFIX = 'shopping_list/';

    /**
     * `@ibexadesign/…` templates that the commerce bundles render by name, not through configuration (inventory A §2,
     * "Controller-hardcoded" and "Form themes"), each a page or partial Helse has to take over:
     * - controllers: the cart, the six checkout steps, quick order, order list and detail, the remote-PIM product card,
     *   the image placeholder, the shopping list pages and the address form the country select re-renders;
     * - Twig runtimes: the order status badge and the discount badge;
     * - form themes: the storefront's (`form_theme … '@ibexadesign/storefront/form_fields.html.twig'`) and the order
     *   search form's. The stock quick order page also names `storefront/quick_order_form_fields.html.twig`, which exists
     *   nowhere (the real file is `cart/component/quick_order/…`), so it is not listed.
     * The login, registration, password and user settings pages are collected from their siteaccess parameters.
     * `shopping_list/*` also need the shopping list bundle.
     */
    private const array STOREFRONT_TEMPLATES = [
        'cart/view.html.twig',
        'checkout/step/select_address.html.twig',
        'checkout/step/select_shipping.html.twig',
        'checkout/step/select_billing_address.html.twig',
        'checkout/step/select_payment_method.html.twig',
        'checkout/step/summary.html.twig',
        'checkout/step/complete.html.twig',
        'storefront/quick_order.html.twig',
        'storefront/order/list.html.twig',
        'storefront/order/detail.html.twig',
        'storefront/product_card.html.twig',
        'storefront/component/image_placeholder.svg.twig',
        'address/field_type/content_edit_form/address_country_form.html.twig',
        'order_management/component/status_badge.html.twig',
        'component/discount_badge.html.twig',
        'storefront/form_fields.html.twig',
        'storefront/order/search_form_fields.html.twig',
        'shopping_list/list.html.twig',
        'shopping_list/view.html.twig',
        'shopping_list/create.html.twig',
        'shopping_list/update.html.twig',
        'shopping_list/add.html.twig',
        'shopping_list/no_default_list.html.twig',
    ];

    private const string CORPORATE_BUNDLE = 'IbexaCorporateAccountBundle';
    private const string ORDER_MANAGEMENT_BUNDLE = 'IbexaOrderManagementBundle';
    private const string PORTAL_DESIGN = 'portal';
    private const string ORDERS_PREFIX = 'customer_portal/orders/';

    /**
     * `@ibexadesign/…` pages the corporate portal's controllers render by name (inventory B2, B3), each a page Helse
     * has to take over on the `portal` design: every `customer_portal/**` page and the four admin-theme
     * `corporate_account/**` leaf pages of the member and shipping address forms. The account pages (login,
     * registration, passwords, settings) are not here: their siteaccess parameters name them. The orders pages need
     * the order management bundle.
     */
    private const array PORTAL_TEMPLATES = [
        'customer_portal/dashboard/dashboard.html.twig',
        'customer_portal/full/landing_page.html.twig',
        'customer_portal/members/members.html.twig',
        'customer_portal/address_book/address_book.html.twig',
        'customer_portal/contact/contact.html.twig',
        'customer_portal/orders/past_orders.html.twig',
        'customer_portal/orders/pending_orders.html.twig',
        'customer_portal/pending_orders.html.twig',
        'customer_portal/profile/my_profile.html.twig',
        'customer_portal/profile/my_profile_edit.html.twig',
        'customer_portal/edit/billing_address.html.twig',
        'customer_portal/edit/shipping_address.html.twig',
        'customer_portal/corporate_account_application/create/create_corporate_account_application.html.twig',
        'customer_portal/registration/registration.html.twig',
        'customer_portal/registration/registration_confirmation.html.twig',
        'customer_portal/registration/registration_wait.html.twig',
        'corporate_account/member/create/create_member.html.twig',
        'corporate_account/member/edit/edit_member.html.twig',
        'corporate_account/shipping_address/create/create_shipping_address.html.twig',
        'corporate_account/shipping_address/edit/edit_shipping_address.html.twig',
    ];

    public function __construct(
        private readonly ConfigResolverInterface $configResolver,
        private readonly ?BlockDefinitionFactoryInterface $blockDefinitionFactory = null,
        private readonly ?LayoutDefinitionRegistry $layoutDefinitionRegistry = null,
        /** @var array<string, array{template?: mixed}> `ibexa.field_type.richtext.custom_tags`, global */
        private readonly array $richTextCustomTags = [],
        /** @var array<string, array{template?: mixed}> `ibexa.field_type.richtext.custom_styles`, global */
        private readonly array $richTextCustomStyles = [],
        /** @var array<string, string> `kernel.bundles` */
        private readonly array $bundles = [],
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
            ...$this->storefront(),
            ...$this->portal($siteAccess),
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
     * Every defined custom tag and style, whatever the siteaccess enables. Cohesivo's rich text renderer resolves the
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

    /**
     * Rows `storefront.<template>`: global, the same for every siteaccess.
     *
     * @return iterable<TemplateReference>
     */
    private function storefront(): iterable
    {
        if (!isset($this->bundles[self::STOREFRONT_BUNDLE])) {
            return;
        }

        foreach (self::STOREFRONT_TEMPLATES as $template) {
            if (str_starts_with($template, self::SHOPPING_LIST_PREFIX) && !isset($this->bundles[self::SHOPPING_LIST_BUNDLE])) {
                continue;
            }
            yield new TemplateReference('@ibexadesign/' . $template, 'storefront.' . $template);
        }
    }

    /**
     * Rows `portal.<template>`: the portal pages, for a siteaccess whose design is `portal`, with the corporate
     * account bundle installed.
     *
     * @return iterable<TemplateReference>
     */
    private function portal(string $siteAccess): iterable
    {
        if (!isset($this->bundles[self::CORPORATE_BUNDLE]) || $this->parameter('design', $siteAccess) !== self::PORTAL_DESIGN) {
            return;
        }

        foreach (self::PORTAL_TEMPLATES as $template) {
            if (str_starts_with($template, self::ORDERS_PREFIX) || $template === 'customer_portal/pending_orders.html.twig') {
                if (!isset($this->bundles[self::ORDER_MANAGEMENT_BUNDLE])) {
                    continue;
                }
            }
            yield new TemplateReference('@ibexadesign/' . $template, 'portal.' . $template);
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
