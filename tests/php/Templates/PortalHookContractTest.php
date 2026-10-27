<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

/**
 * The customer portal pages keep the hooks corporate-account's scripts find their controls by (the member status and
 * role buttons and modals, the invitation table, the bulk delete, the sign-in fields): Helse's portal-actions.js boots
 * from the same hooks, and the e2e tests find the controls by them. `tests/fixtures/portal-hooks.json` lists them per
 * stock page (regenerate it with `php tests/tools/portal-hooks.php <ibexa-dir>`). The walk is HookContractTestCase's;
 * the portal frame is chrome it never enters.
 */
final class PortalHookContractTest extends HookContractTestCase
{
    /**
     * Fixture pages Helse does not ship yet. Tasks 9-12 remove the names they rewrite; Task 12 leaves it empty.
     */
    private const array PENDING = [
        // Dashboard, landing page, profile, password change
        'customer_portal/dashboard/dashboard.html.twig',
        'customer_portal/full/landing_page.html.twig',
        'customer_portal/page_builder/blocks/no_sales_rep_context.html.twig',
        'customer_portal/page_builder/blocks/sales_rep.html.twig',
        'customer_portal/profile/my_profile.html.twig',
        'customer_portal/profile/my_profile_edit.html.twig',
        'customer_portal/account/change_password/index.html.twig',
        // Members
        'customer_portal/members/members.html.twig',
        'corporate_account/member/create/create_member.html.twig',
        'corporate_account/member/edit/edit_member.html.twig',
        // Organization (contact, addresses) and the business application
        'customer_portal/contact/contact.html.twig',
        'customer_portal/address_book/address_book.html.twig',
        'customer_portal/edit/billing_address.html.twig',
        'customer_portal/edit/shipping_address.html.twig',
        'corporate_account/shipping_address/create/create_shipping_address.html.twig',
        'corporate_account/shipping_address/edit/edit_shipping_address.html.twig',
        'customer_portal/corporate_account_application/create/create_corporate_account_application.html.twig',
        'customer_portal/registration/registration.html.twig',
        'customer_portal/registration/registration_confirmation.html.twig',
        'customer_portal/registration/registration_wait.html.twig',
        // Orders
        'customer_portal/orders/past_orders.html.twig',
        'customer_portal/orders/pending_orders.html.twig',
        'customer_portal/pending_orders.html.twig',
    ];

    protected static function fixtureFile(): string
    {
        return __DIR__ . '/../../fixtures/portal-hooks.json';
    }

    protected static function pending(): array
    {
        return self::PENDING;
    }

    protected static function extraChrome(): array
    {
        return [
            'customer_portal/layout.html.twig',
            'customer_portal/layout_with_menu.html.twig',
            'customer_portal/edit_layout.html.twig',
            'customer_portal/menu.html.twig',
            'user/auth_layout.html.twig',
        ];
    }

    public function testFixtureHasTheSignInHooksTheHelseLoginCarries(): void
    {
        $login = self::fixture()['customer_portal/account/login/index.html.twig'] ?? null;

        self::assertNotNull($login);
        self::assertSame(['ibexa-ca-login__btn--sign-in', 'ibexa-ca-login__input--name', 'ibexa-ca-login__input--password'], $login['classes']);
    }

    public function testFixtureHasTheMemberActionHooks(): void
    {
        $members = self::fixture()['customer_portal/members/members.html.twig'] ?? null;

        self::assertNotNull($members);
        foreach (['ibexa-ca-user-status-change-btn', 'ibexa-ca-user-change-role-btn', 'ibexa-ca-invitation-table__copy-link-btn', 'ibexa-ca-invite-members'] as $class) {
            self::assertContains($class, $members['classes']);
        }
        foreach (['data-status-change-type', 'data-href', 'data-username', 'data-user-id', 'data-current-role-id', 'data-link'] as $data) {
            self::assertContains($data, $members['data']);
        }
    }

    /** Only what corporate-account's scripts read is pinned: no admin-ui widget options, no stock styling classes. */
    public function testFixturePinsScriptHooksOnly(): void
    {
        foreach (self::fixture() as $name => $hooks) {
            self::assertSame(['classes', 'data', 'ids', 'names', 'forms'], array_keys($hooks), $name);
            foreach ($hooks['data'] as $data) {
                self::assertDoesNotMatchRegularExpression('/^data-(bs-|tooltip-|click$)/', $data, $name);
            }
            self::assertNotContains('ibexa-ca-login__actions-headline', $hooks['classes'], $name);
        }
    }

    /**
     * The stock forms the scripts address are pinned by name and by the ids Symfony renders for them; the address book's
     * default-address radios are not (Helse posts the stock form from a per-card button instead, no script needed).
     */
    public function testFixturePinsTheStockFormsTheScriptsAddress(): void
    {
        $fixture = self::fixture();
        $members = $fixture['customer_portal/members/members.html.twig'];
        $addresses = $fixture['customer_portal/address_book/address_book.html.twig'];

        self::assertSame(['ibexa_user_invitation_reinvite-form', 'ibexa_user_invitation_resend-form'], $members['names']);
        foreach (['member_role_change_member_user', 'member_role_change_member_company', 'member_role_change_new_role', 'ibexa_user_invitation_resend-form', 'ibexa_user_invitation_reinvite-form'] as $id) {
            self::assertContains($id, $members['ids']);
        }
        self::assertSame(['ibexa_user_invitation_reinvite-form' => 'invitation_reinvite_form', 'ibexa_user_invitation_resend-form' => 'invitation_resend_form', 'member_role_change' => 'change_role_form'], $members['forms']);
        self::assertSame(['company_update_default_shipping_address'], $addresses['names']);
        self::assertSame(['company_update_default_shipping_address_address'], $addresses['ids']);
        self::assertSame(['company_update_default_shipping_address' => 'default_shipping_form'], $addresses['forms']);
        self::assertNotContains('updateDefaultShippingAddress', $addresses['names']);
    }

    public function testAFormRenderedHookIsKeptByRenderingTheStockForm(): void
    {
        $forms = ['member_role_change' => 'change_role_form'];

        self::assertTrue(self::rendersOwningForm('{{ form_start(change_role_form) }}', 'ids', 'member_role_change_new_role', $forms));
        self::assertTrue(self::rendersOwningForm("{% include 'x' with {form: change_role_form} %}", 'names', 'member_role_change', $forms));
        self::assertFalse(self::rendersOwningForm('{{ form_start(other_form) }}', 'ids', 'member_role_change_new_role', $forms));
        self::assertFalse(self::rendersOwningForm('{{ form_start(change_role_form) }}', 'ids', 'member_role_changer', $forms));
        self::assertFalse(self::rendersOwningForm('{{ form_start(change_role_form) }}', 'classes', 'member_role_change', $forms));
        self::assertFalse(self::rendersOwningForm('{# change_role_form #}', 'ids', 'member_role_change_new_role', $forms));
    }

    public function testThePortalFrameIsChrome(): void
    {
        self::assertSame([], self::followed("{% extends '@ibexadesign/customer_portal/layout_with_menu.html.twig' %}"));
        self::assertSame([], self::followed("{% extends '@ibexadesign/customer_portal/edit_layout.html.twig' %}"));
        self::assertSame(['components/icon.html.twig'], self::followed(
            "{% embed '@ibexadesign/customer_portal/layout.html.twig' %}{% endembed %}{% include '@ibexadesign/components/icon.html.twig' %}",
        ));
    }
}
