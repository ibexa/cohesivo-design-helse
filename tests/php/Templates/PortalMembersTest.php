<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

/**
 * The portal's members page (the active users and the invitations) and the member create and edit pages.
 */
final class PortalMembersTest extends TemplateTestCase
{
    private const string MEMBERS = '@ibexadesign/customer_portal/members/members.html.twig';
    private const string CREATE = '@ibexadesign/corporate_account/member/create/create_member.html.twig';
    /** The stock role identifiers (label => id), and a role of a project's own. */
    public const array ROLES = ['Company admin' => '20', 'Company buyer' => '21', 'Auditor' => '22'];

    private const string EDIT = '@ibexadesign/corporate_account/member/edit/edit_member.html.twig';

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        $twig->addExtension(new FormExtension());
        $twig->addFilter(new TwigFilter('ibexa_short_date', static fn (\DateTimeInterface $date): string => $date->format('d/m/Y')));
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    /**
     * Keeps a `%username%` of a translation, which the dialog script fills, and shows any parameter given to it.
     */
    protected function translator(): TranslatorInterface
    {
        return new class() implements TranslatorInterface {
            public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                $text = match ($id) {
                    'portal.member.deactivate.question' => 'Deactivate %username%?',
                    'portal.role.company_admin' => 'Administrator',
                    'portal.role.company_buyer' => 'Buyer',
                    default => (string)$id,
                };

                return strtr($text, $parameters);
            }

            public function getLocale(): string
            {
                return 'en';
            }
        };
    }

    /**
     * @return array<string, callable>
     */
    private static function functions(): array
    {
        return [
            'helse_is_portal' => static fn (): bool => true,
            'is_granted' => static fn (): bool => true,
            'ibexa_render_content' => static fn (): string => '',
            'knp_menu_get' => static fn (string $name, array $path = [], array $options = []): object => (object)['name' => $name],
            'knp_menu_render' => static fn (object $menu, array $options = []): string => '<ul data-menu="' . $menu->name . '"></ul>',
            // The stock user field: its value has the account's e-mail and whether it is enabled.
            'ibexa_field_value' => static fn (object $user, string $identifier): object => (object)['enabled' => $user->enabled, 'email' => $user->email],
            'ibexa_is_invitation_expired' => static fn (object $invitation): bool => $invitation->expired,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function app(): array
    {
        return ['app' => (object)[
            'request' => (object)['locale' => 'en', 'baseUrl' => '', 'pathInfo' => '/corporate/customer-portal/members', 'uri' => 'https://example.test/corporate/customer-portal/members'],
            'flashes' => [],
            // Id 10 is the signed-in member (Anna Admin).
            'user' => (object)['APIUser' => (object)['id' => 10, 'name' => 'Anna Admin']],
        ]];
    }

    private static function member(int $id, string $name, string $email, string $role, bool $enabled): object
    {
        $user = (object)['id' => $id, 'enabled' => $enabled, 'email' => $email];
        $roleValue = (object)['id' => $id + 100, 'identifier' => $role];

        return new class($id, $name, $user, $roleValue) {
            public function __construct(public int $id, public string $name, private readonly object $user, private readonly object $role)
            {
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getUser(): object
            {
                return $this->user;
            }

            public function getRole(): object
            {
                return $this->role;
            }
        };
    }

    /**
     * @return list<object>
     */
    private static function people(): array
    {
        return [
            self::member(10, 'Anna Admin', 'anna@example.test', 'Company admin', true),
            self::member(11, 'Bob Buyer', 'bob@example.test', 'Company buyer', true),
            self::member(12, 'Cleo Closed', 'cleo@example.test', 'Company buyer', false),
        ];
    }

    private static function invitation(string $hash, string $email, bool $expired): object
    {
        return new class($hash, $email, $expired) {
            public function __construct(private readonly string $hash, private readonly string $email, public bool $expired)
            {
            }

            public function getHash(): string
            {
                return $this->hash;
            }

            public function getEmail(): string
            {
                return $this->email;
            }

            public function getRole(): object
            {
                return (object)['identifier' => 'Company buyer'];
            }

            public function createdAt(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2026-10-01');
            }

            public function getSiteAccessIdentifier(): string
            {
                return 'corporate';
            }
        };
    }

    /**
     * @return array<string, mixed> the stock MembersView parameters
     */
    private static function view(bool $admin, ?array $members = null, array $invitations = []): array
    {
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();

        $search = $factory->createNamedBuilder('member_search', FormType::class, null, ['method' => 'GET'])
            ->add('query', TextType::class, ['required' => false])
            ->getForm();

        $member = $factory->createNamedBuilder('member', FormType::class)
            ->add('user', HiddenType::class)
            ->add('company', HiddenType::class);
        $role = $factory->createNamedBuilder('member_role_change', FormType::class, null, ['action' => '/corporate/customer-portal/members/change_role'])
            ->add('new_role', ChoiceType::class, ['choices' => self::ROLES])
            ->add($member)
            ->add('change', SubmitType::class)
            ->getForm();

        // The entry type of the stock form: an e-mail and a role.
        $invite = $factory->createNamedBuilder('invite_members', FormType::class)
            ->add('invitations', CollectionType::class, [
                'entry_type' => InvitationEntryType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'data' => [[]],
                'label' => false,
            ])
            ->add('send', SubmitType::class)
            ->getForm();

        $resend = $factory->createNamed('ibexa_user_invitation_resend-form', HiddenType::class);
        $reinvite = $factory->createNamed('ibexa_user_invitation_reinvite-form', HiddenType::class);

        $rows = $members ?? self::people();
        $permitted = array_fill_keys(array_map(static fn (object $row): int => $row->id, $rows), $admin);

        return self::app() + [
            'company' => (object)['id' => 7, 'name' => 'Willbur & Smith LTD'],
            'members' => new Pagerfanta(new ArrayAdapter($rows)),
            'invitations' => $invitations,
            'members_search_form' => $search->createView(),
            'change_role_form' => $role->createView(),
            'invitation_form' => $invite->createView(),
            'invitation_resend_form' => $resend->createView(),
            'invitation_reinvite_form' => $reinvite->createView(),
            'can_invite' => $admin,
            'can_assign_role_map' => $admin ? $permitted : [],
            'can_edit_member_map' => $admin ? $permitted : [],
        ];
    }

    private function members(bool $admin, ?array $members = null, array $invitations = []): string
    {
        return $this->render(self::MEMBERS, self::view($admin, $members, $invitations), self::functions());
    }

    // The page

    public function testThePageHasTwoStackedSectionsWithInPageLinks(): void
    {
        $html = $this->members(true);

        self::assertMatchesRegularExpression('#<h1 class="portal__title">portal\.members\.title</h1>#', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="\#members-active"[^>]*>portal\.members\.activeUsers</a>#', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="\#members-invitations"[^>]*>portal\.members\.invitations</a>#', $html);
        self::assertMatchesRegularExpression('#<h2[^>]*id="members-active"[^>]*>portal\.members\.activeUsers</h2>#', $html);
        self::assertMatchesRegularExpression('#<h2[^>]*id="members-invitations"[^>]*>portal\.members\.invitations</h2>#', $html);
        self::assertStringNotContainsString('role="tablist"', $html);
    }

    public function testTheSearchFormIsAGetFormOfTheStockFieldName(): void
    {
        $html = $this->members(false);

        self::assertMatchesRegularExpression('#<form name="member_search" method="get"#', $html);
        self::assertStringContainsString('name="member_search[query]"', $html);
        self::assertStringContainsString('order.search', $html);
    }

    // A buyer

    public function testABuyerSeesTheMembersButNoControls(): void
    {
        // Even given an invitation, a buyer gets no invitations section: it is the inviter's.
        $html = $this->members(false, null, [self::invitation('abc123', 'secret-invite@example.test', false)]);
        self::assertStringNotContainsString('secret-invite@example.test', $html);
        self::assertStringNotContainsString('portal.invitations.invite', $html);
        self::assertStringNotContainsString('<h2 class="portal-section__title" id="members-invitations"', $html);

        self::assertStringContainsString('Anna Admin', $html);
        self::assertStringContainsString('bob@example.test', $html);
        self::assertStringContainsString('>Buyer</td>', $html);
        self::assertStringNotContainsString('company_buyer', $html);
        self::assertSame(3, substr_count($html, 'class="table__row'));
        foreach (['ibexa-ca-user-status-change-btn', 'ibexa-ca-user-change-role-btn', 'ibexa-ca-user-role-change-modal', 'ibexa-ca-user-status-change-confirmation-modal', 'customer_portal.edit_member', 'member_role_change', 'invite_members', 'ibexa-ca-invite-members', 'members-invitations', 'ibexa_user_invitation'] as $absent) {
            self::assertStringNotContainsString($absent, $html, $absent);
        }
        self::assertStringNotContainsString('portal-dialog', $html);
    }

    public function testAMapThatDoesNotListAMemberDeniesIt(): void
    {
        $view = self::view(true);
        $view['can_edit_member_map'] = [11 => true];
        $view['can_assign_role_map'] = [];
        $html = $this->render(self::MEMBERS, $view, self::functions());

        self::assertSame(1, substr_count($html, 'customer_portal.edit_member?memberId=11'));
        self::assertStringNotContainsString('memberId=12', $html);
        self::assertStringNotContainsString('ibexa-ca-user-change-role-btn', $html);
    }

    // An admin

    public function testAnAdminSeesEditRoleAndStatusControlsPerMember(): void
    {
        $html = $this->members(true);

        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.corporate_account\.customer_portal\.edit_member\?memberId=11"[^>]*>portal\.member\.edit#', $html);
        self::assertSame(3, substr_count($html, 'ibexa-ca-user-change-role-btn'));
        self::assertMatchesRegularExpression('#<button type="button" class="[^"]*ibexa-ca-user-change-role-btn[^"]*" data-user-id="11" data-company-id="7" data-current-role-id="111"#', $html);
        // Bob is active: deactivate. Cleo is not: activate. Nobody changes their own status.
        self::assertMatchesRegularExpression('#ibexa-ca-user-status-change-btn[^>]*data-status-change-type="deactivate" data-username="Bob Buyer" data-href="ibexa\.corporate_account\.customer_portal\.deactivate_member\?memberId=11"#', $html);
        self::assertMatchesRegularExpression('#ibexa-ca-user-status-change-btn[^>]*data-status-change-type="activate" data-username="Cleo Closed" data-href="ibexa\.corporate_account\.customer_portal\.activate_member\?memberId=12"#', $html);
        self::assertSame(2, substr_count($html, 'ibexa-ca-user-status-change-btn'));
        self::assertStringNotContainsString('data-username="Anna Admin"', $html);
    }

    public function testTheRoleDialogCarriesTheStockFormAndItsIds(): void
    {
        $html = $this->members(true);

        self::assertMatchesRegularExpression('#<dialog class="portal-dialog ibexa-ca-user-role-change-modal"[^>]*aria-labelledby="([^"]+)"#', $html);
        self::assertStringContainsString('id="member_role_change_new_role"', $html);
        self::assertStringContainsString('id="member_role_change_member_user"', $html);
        self::assertStringContainsString('id="member_role_change_member_company"', $html);
        // The stock route, as the stock modal posts it.
        self::assertStringContainsString('action="ibexa.corporate_account.customer_portal.change_corporate_role?"', $html);
        self::assertStringContainsString('portal.member.newRole', $html);
        self::assertStringContainsString('data-helse="portal-dialog-close"', $html);
    }

    public function testTheStatusPillsUseTheTones(): void
    {
        $html = $this->members(true);

        self::assertSame(2, preg_match_all('#<span class="status-badge status-badge--success[^"]*">portal\.member\.status\.active</span>#', $html));
        self::assertSame(1, preg_match_all('#<span class="status-badge status-badge--neutral[^"]*">portal\.member\.status\.inactive</span>#', $html));
    }

    public function testTheTableStacksOnPhonesWithDataLabels(): void
    {
        $html = $this->members(true);

        foreach (['portal.member.name', 'auth.email', 'portal.member.role', 'portal.member.status'] as $label) {
            self::assertStringContainsString('data-label="' . $label . '"', $html);
        }
        self::assertMatchesRegularExpression('#<th scope="col" class="table__head-cell">portal\.member\.name</th>#', $html);
    }

    public function testNoMembersShowTheEmptyStateInsteadOfATable(): void
    {
        $html = $this->members(true, []);

        self::assertStringContainsString('portal.members.noMembers', $html);
        self::assertStringNotContainsString('<th scope="col"', $html);
    }

    // The confirmations

    public function testTheDeactivateActionRendersAConfirmationDialog(): void
    {
        $html = $this->members(true);

        self::assertMatchesRegularExpression('#<dialog class="portal-dialog ibexa-ca-user-status-change-confirmation-modal"[^>]*aria-labelledby="([^"]+)"#', $html);
        self::assertStringContainsString('data-title-deactivate="portal.member.deactivate.title"', $html);
        // The question keeps `%username%` for the script to fill: the template passes no parameter.
        self::assertStringContainsString('data-question-deactivate="Deactivate %username%?"', $html);
        self::assertStringContainsString('data-note-deactivate="portal.member.deactivate.note"', $html);
        self::assertStringContainsString('data-title-activate="portal.member.activate.title"', $html);
        self::assertMatchesRegularExpression('#<button type="submit" class="[^"]*ibexa-ca-user-status-change-confirmation-modal__deactivate-btn[^"]*"[^>]*>\s*portal\.member\.deactivate\.confirm\s*</button>#', $html);
        self::assertMatchesRegularExpression('#<button type="submit" class="[^"]*ibexa-ca-user-status-change-confirmation-modal__activate-btn[^"]*"[^>]*>\s*portal\.member\.activate\.confirm\s*</button>#', $html);
        self::assertStringContainsString('class="portal-dialog__title"', $html);
        self::assertStringContainsString('ibexa-ca-user-status-change-confirmation-modal__question', $html);
        self::assertStringContainsString('ibexa-ca-user-status-change-confirmation-modal__note', $html);
        self::assertMatchesRegularExpression('#<form method="post" class="portal-dialog__form"#', $html);
        // The label of the dialog is the title the script fills.
        preg_match('#ibexa-ca-user-status-change-confirmation-modal"[^>]*aria-labelledby="([^"]+)"#', $html, $label);
        self::assertStringContainsString('id="' . $label[1] . '"', $html);
    }

    // The invitations

    public function testNoInvitationsShowTheEmptyState(): void
    {
        $html = $this->members(true);

        self::assertStringContainsString('portal.invitations.empty', $html);
        self::assertStringNotContainsString('ibexa-ca-invitation-table', $html);
    }

    public function testTheInviteFormIsThePortalFormWithTheStockFields(): void
    {
        $html = $this->members(true);

        self::assertMatchesRegularExpression('#<form name="invite_members" method="post"[^>]*action="ibexa\.corporate_account\.customer_portal\.company\.invite\?"#', $html);
        self::assertStringContainsString('ibexa-ca-invite-members', $html);
        self::assertStringContainsString('ibexa-ca-invite-members__entry-email', $html);
        self::assertStringContainsString('name="invite_members[invitations][0][email]"', $html);
        self::assertStringContainsString('name="invite_members[invitations][0][role]"', $html);
        self::assertStringContainsString('name="invite_members[send]"', $html);
        self::assertStringContainsString('portal.invitations.send', $html);
    }

    public function testAPendingInvitationIsAnAccentPillWithCopyAndResend(): void
    {
        $html = $this->members(true, null, [self::invitation('abc123', 'new@example.test', false)]);

        self::assertStringNotContainsString('portal.invitations.empty', $html);
        self::assertStringContainsString('new@example.test', $html);
        self::assertStringContainsString('01/10/2026', $html);
        self::assertMatchesRegularExpression('#<span class="status-badge status-badge--accent[^"]*">portal\.invitations\.pending</span>#', $html);
        self::assertMatchesRegularExpression('#ibexa-ca-invitation-table__copy-link-btn[^>]*data-link="ibexa\.user\.from_invite\.register\?inviteHash=abc123&(?:amp;)?siteaccess=corporate"[^>]*data-copied-label="portal\.invitations\.copied"#', $html);
        self::assertMatchesRegularExpression('#ibexa-ca-invitation-table__resend-btn[^>]*data-invite-hash="abc123"#', $html);
        self::assertStringNotContainsString('__reinvite-btn"', $html);
        self::assertStringNotContainsString('portal.invitations.expired', $html);
    }

    public function testAnExpiredInvitationOffersReinviteOnly(): void
    {
        $html = $this->members(true, null, [self::invitation('old999', 'late@example.test', true)]);

        self::assertMatchesRegularExpression('#<span class="status-badge status-badge--neutral[^"]*">portal\.invitations\.expired</span>#', $html);
        self::assertMatchesRegularExpression('#ibexa-ca-invitation-table__reinvite-btn[^>]*data-invite-hash="old999"#', $html);
        self::assertStringNotContainsString('copy-link-btn"', $html);
        self::assertStringNotContainsString('__resend-btn"', $html);
    }

    public function testTheStockResendAndReinviteFormsArePosted(): void
    {
        $html = $this->members(true, null, [self::invitation('abc123', 'new@example.test', false)]);

        self::assertMatchesRegularExpression('#<form name="ibexa_user_invitation_resend-form" method="post" action="ibexa\.corporate_account\.customer_portal\.company\.resend\?"#', $html);
        self::assertMatchesRegularExpression('#<form name="ibexa_user_invitation_reinvite-form" method="post" action="ibexa\.corporate_account\.customer_portal\.company\.reinvite\?"#', $html);
        self::assertStringContainsString('id="ibexa_user_invitation_resend-form"', $html);
        self::assertStringContainsString('id="ibexa_user_invitation_reinvite-form"', $html);
    }

    // Create and edit

    private static function editForm(string $name, string $save): FormView
    {
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $builder = $factory->createNamedBuilder($name, FormType::class);
        $fields = $builder->create('fieldsData', FormType::class);
        $fields->add('first_name', TextType::class, ['label' => 'First name']);
        $builder->add($fields);
        $builder->add('role', ChoiceType::class, ['choices' => self::ROLES]);
        $builder->add($save, SubmitType::class);
        $builder->add('cancel', SubmitType::class);

        return $builder->getForm()->createView();
    }

    public function testCreateMemberIsAnEditPageSavedByTheStockCreateButton(): void
    {
        $html = $this->render(self::CREATE, self::app() + ['form' => self::editForm('member_create', 'create'), 'content_type' => (object)['name' => 'Member']], self::functions());

        self::assertMatchesRegularExpression('#<h1 class="portal__title">portal\.member\.createTitle</h1>#', $html);
        self::assertSame(1, substr_count($html, 'name="member_create[create]"'));
        self::assertStringNotContainsString('name="member_create[cancel]"', $html);
        self::assertStringContainsString('name="member_create[fieldsData][first_name]"', $html);
        // The role is a row with Helse's label.
        self::assertMatchesRegularExpression('#<label[^>]*for="member_create_role"[^>]*>portal\.member\.role#', $html);
        self::assertMatchesRegularExpression('#<a href="ibexa\.corporate_account\.customer_portal\.members\?" class="btn btn--ghost">portal\.cancel</a>#', $html);
    }

    public function testEditMemberShowsTheMembersNameAndIsSavedByTheStockUpdateButton(): void
    {
        $html = $this->render(self::EDIT, self::app() + [
            'form' => self::editForm('member_edit', 'update'),
            'member' => self::member(11, 'Bob Buyer', 'bob@example.test', 'Company buyer', true),
            'content_type' => (object)['name' => 'Member'],
        ], self::functions());

        self::assertMatchesRegularExpression('#<h1 class="portal__title">portal\.member\.editTitle</h1>#', $html);
        self::assertSame(1, substr_count($html, 'name="member_edit[update]"'));
        self::assertStringNotContainsString('name="member_edit[cancel]"', $html);
        self::assertMatchesRegularExpression('#<label[^>]*for="member_edit_role"[^>]*>portal\.member\.role#', $html);
    }

    // Role words

    public function testRolesAreWordedByOneHelperInBothTablesAndEverySelect(): void
    {
        $html = $this->members(true, [
            ...self::people(),
            self::member(13, 'Dora Custom', 'dora@example.test', 'Auditor', true),
        ], [self::invitation('abc123', 'new@example.test', false)]);

        // Tables: the Helse words, a project's own role by its identifier.
        self::assertStringContainsString('>Administrator</td>', $html);
        self::assertStringContainsString('>Buyer</td>', $html);
        self::assertStringContainsString('>Auditor</td>', $html);
        self::assertStringNotContainsString('Company admin', $html);
        self::assertStringNotContainsString('Company buyer', $html);
        // The role dialog and the invite entry: the stock name, id and values, the same words.
        foreach (['member_role_change_new_role' => 'member_role_change[new_role]', 'invite_members_invitations_0_role' => 'invite_members[invitations][0][role]'] as $id => $name) {
            self::assertMatchesRegularExpression('#<select id="' . preg_quote($id, '#') . '" name="' . preg_quote($name, '#') . '"[^>]*>\s*<option value=""[^>]*>field\.select</option>\s*<option value="20">Administrator</option>\s*<option value="21">Buyer</option>\s*<option value="22">Auditor</option>\s*</select>#', $html, $id);
        }
    }

    public function testTheSelectsOfCreateAndEditMemberUseTheSameWords(): void
    {
        foreach ([[self::CREATE, 'member_create', 'create'], [self::EDIT, 'member_edit', 'update']] as [$template, $name, $save]) {
            $html = $this->render($template, self::app() + [
                'form' => self::editForm($name, $save),
                'member' => self::member(11, 'Bob Buyer', 'bob@example.test', 'Company buyer', true),
                'content_type' => (object)['name' => 'Member'],
            ], self::functions());

            self::assertMatchesRegularExpression('#<select id="' . $name . '_role" name="' . $name . '\[role\]"[^>]*>.*<option value="20">Administrator</option>\s*<option value="21">Buyer</option>\s*<option value="22">Auditor</option>#s', $html, $name);
            self::assertStringNotContainsString('Company admin', $html);
        }
    }

    // Empty states and the search label

    public function testAnEmptySearchResultAsksForAnotherName(): void
    {
        $view = self::view(true, []);
        $form = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('member_search', FormType::class, ['query' => 'zzz'], ['method' => 'GET'])
            ->add('query', TextType::class, ['required' => false])->getForm();
        $view['members_search_form'] = $form->createView();
        $html = $this->render(self::MEMBERS, $view, self::functions());

        self::assertStringContainsString('portal.members.empty', $html);
        self::assertStringContainsString('portal.members.emptyText', $html);
        self::assertStringNotContainsString('portal.members.noMembers', $html);
    }

    public function testACompanyWithoutMembersDoesNotAskForAnotherName(): void
    {
        $html = $this->members(true, []);

        self::assertStringContainsString('portal.members.noMembers', $html);
        self::assertStringNotContainsString('portal.members.emptyText', $html);
    }

    public function testTheSearchFieldHasAVisuallyHiddenLabel(): void
    {
        $html = $this->members(false);

        self::assertMatchesRegularExpression('#<label for="members-search" class="sr-only">portal\.members\.searchLabel</label>#', $html);
        self::assertStringContainsString('id="members-search"', $html);
    }
}
