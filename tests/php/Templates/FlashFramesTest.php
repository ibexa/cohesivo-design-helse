<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

/**
 * Flash messages render only in the controller-page frames, never in the pagelayout (a content view may be shared
 * from a cache): `user/auth_layout` (sign-in, registration, password and settings pages), `customer_portal/layout`
 * (every portal page) and the storefront `account_layout` (orders, shopping lists, storefront settings and password).
 * Each reads the bag once, and only when the request has a session.
 */
final class FlashFramesTest extends TemplateTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function frames(): iterable
    {
        yield 'auth layout' => ["{% extends '@ibexadesign/user/auth_layout.html.twig' %}{% block auth_body %}<p class=\"page-body\">Body</p>{% endblock %}"];
        yield 'portal layout' => ["{% extends '@ibexadesign/customer_portal/layout.html.twig' %}{% block content %}<p class=\"page-body\">Body</p>{% endblock %}"];
        yield 'portal layout with menu' => ["{% extends '@ibexadesign/customer_portal/layout_with_menu.html.twig' %}{% block content %}<p class=\"page-body\">Body</p>{% endblock %}"];
        yield 'storefront account layout' => ["{% extends '@ibexadesign/storefront/account_layout.html.twig' %}{% block account_content %}<p class=\"page-body\">Body</p>{% endblock %}"];
    }

    /**
     * An `app` whose flash bag counts its reads; `$session` is what `hasPreviousSession()` answers.
     */
    private static function app(int &$reads, bool $session = true): object
    {
        $request = new class($session) {
            public string $locale = 'en';

            public string $baseUrl = '';

            public string $pathInfo = '/en/user/settings';

            public string $uri = 'https://example.test/en/user/settings';

            public function __construct(private readonly bool $session)
            {
            }

            public function hasPreviousSession(): bool
            {
                return $this->session;
            }

            public function get(string $key): mixed
            {
                return null;
            }
        };

        return new class($request, static function () use (&$reads, $session): array {
            if (!$session) {
                throw new \LogicException('app.flashes must not be read without a session');
            }
            ++$reads;

            return ['success' => ['Saved']];
        }) {
            public ?object $user = null;

            public function __construct(public readonly object $request, private readonly \Closure $read)
            {
            }

            public function getFlashes(): array
            {
                return ($this->read)();
            }
        };
    }

    private function frame(string $page, object $app): string
    {
        return $this->render('page.html.twig', ['app' => $app], [
            'is_granted' => static fn (): bool => false,
            'ibexa_render_content' => static fn (): string => '',
            'knp_menu_get' => static fn (string $name): object => (object)['name' => $name],
            'knp_menu_render' => static fn (object $menu): string => '<ul data-menu="' . $menu->name . '"></ul>',
        ], ['page.html.twig' => $page]);
    }

    /**
     * @dataProvider frames
     */
    public function testAFlashRendersOnceInMainAboveThePage(string $page): void
    {
        $reads = 0;
        $html = $this->frame($page, self::app($reads));

        self::assertSame(1, substr_count($html, 'Saved'));
        self::assertSame(1, $reads, 'the bag is read once');
        self::assertMatchesRegularExpression('#<main[^>]*>.*<div class="flashes">.*notice--success.*Saved.*class="page-body".*</main>#s', $html);
    }

    /**
     * @dataProvider frames
     */
    public function testWithoutASessionTheBagIsNotRead(string $page): void
    {
        $reads = 0;
        $html = $this->frame($page, self::app($reads, false));

        self::assertStringNotContainsString('class="flashes"', $html);
        self::assertStringContainsString('class="page-body"', $html);
    }
}
