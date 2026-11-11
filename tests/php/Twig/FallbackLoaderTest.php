<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\DesignHelse\Twig\FallbackLoader;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

final class FallbackLoaderTest extends TestCase
{
    private const THEME = __DIR__ . '/../../../src/bundle/Resources/views/themes/helse';

    /** @var list<array{string, string, array<string, mixed>}> */
    private array $logs = [];

    private function designLoader(): FilesystemLoader
    {
        $loader = new FilesystemLoader();
        $loader->addPath(self::THEME, 'ibexadesign');

        return $loader;
    }

    private function fallbackLoader(?FilesystemLoader $designLoader = null): FallbackLoader
    {
        $logs = &$this->logs;
        $logger = new class($logs) extends AbstractLogger {
            /** @param list<array{string, string, array<string, mixed>}> $logs */
            public function __construct(private array &$logs)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logs[] = [(string)$level, (string)$message, $context];
            }
        };

        return new FallbackLoader($designLoader ?? $this->designLoader(), $logger);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mappings(): iterable
    {
        yield 'full' => ['@ibexadesign/full/article.html.twig', 'full'];
        yield 'line' => ['@ibexadesign/line/article.html.twig', 'line'];
        yield 'embed' => ['@ibexadesign/embed/image.html.twig', 'embed'];
        yield 'embed_inline' => ['@ibexadesign/embed_inline/article.html.twig', 'embed'];
        yield 'blocks' => ['@ibexadesign/blocks/teaser/grid.html.twig', 'block'];
        yield 'layouts' => ['@ibexadesign/layouts/left_sidebar.html.twig', 'layout'];
        yield 'richtext custom style' => ['@ibexadesign/field_type/ibexa_richtext/custom_styles/lead.html.twig', 'richtext'];
        yield 'richtext custom tag' => ['@ibexadesign/fields/ibexa_richtext/custom_tags/factbox.html.twig', 'richtext'];
        // Pages Cohesivo renders directly (login, registration, password, error pages): they need the whole chrome.
        yield 'security page' => ['@ibexadesign/security/register.html.twig', 'page'];
        yield 'security layout' => ['@ibexadesign/security/_security_layout.html.twig', 'page'];
        yield 'user page' => ['@ibexadesign/user/forgot_password/index.html.twig', 'page'];
        yield 'portal page' => ['@ibexadesign/customer_portal/dashboard/dashboard.html.twig', 'page'];
        yield 'portal admin page' => ['@ibexadesign/corporate_account/member/create/create_member.html.twig', 'page'];
        yield 'storefront security page' => ['@ibexadesign/storefront/security/login.html.twig', 'page'];
        yield 'storefront user page' => ['@ibexadesign/storefront/user_settings_list.html.twig', 'page'];
        yield 'storefront mail stays any' => ['@ibexadesign/storefront/user/mail/reset.html.twig', 'any'];
        yield 'storefront other stays any' => ['@ibexadesign/storefront/cart/thing.html.twig', 'any'];
        yield 'account page' => ['@ibexadesign/account/login/index.html.twig', 'page'];
        yield 'exception page' => ['@ibexadesign/exceptions/404.html.twig', 'page'];
        yield 'error page' => ['@ibexadesign/errors/500.html.twig', 'page'];
        yield 'search page' => ['@ibexadesign/search/index.html.twig', 'page'];
        yield 'other page layout' => ['@ibexadesign/security_pagelayout.html.twig', 'page'];
        // An e-mail body must not get the site chrome.
        yield 'mail under a page prefix' => ['@ibexadesign/user/forgot_password/mail/forgot_user_password.html.twig', 'any'];
        yield 'mail basename under a page prefix' => ['@ibexadesign/user/mail.html.twig', 'any'];
        yield 'ibexa_richtext custom tag' => ['@ibexadesign/ibexa_richtext/custom_tags/ezyoutube.html.twig', 'richtext'];
        yield 'other field type' => ['@ibexadesign/field_type/ibexa_string/x.html.twig', 'any'];
        yield 'other dir' => ['@ibexadesign/zone/zone.html.twig', 'any'];
        yield 'top level' => ['@ibexadesign/missing.html.twig', 'any'];
    }

    /**
     * @dataProvider mappings
     */
    public function testMapsMissingDesignTemplateToFallback(string $name, string $fallback): void
    {
        $loader = $this->fallbackLoader();

        self::assertTrue($loader->exists($name));
        $source = $loader->getSourceContext($name);
        self::assertSame(realpath(self::THEME . '/_fallback/' . $fallback . '.html.twig'), realpath($source->getPath()));
        // The requested name is kept so `_self` and Twig error messages point at the template that is missing.
        self::assertSame($name, $source->getName());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function aliases(): iterable
    {
        yield 'card_tall article' => ['@ibexadesign/card_tall/article.html.twig', 'card/article'];
        // Helse has no card/qualifio_campaign, so the target's default stands in.
        yield 'targeting without a same-named card' => ['@ibexadesign/targeting/qualifio_campaign.html.twig', 'card/default'];
        yield 'wide image teaser by view type' => ['@ibexadesign/block_teaser_image_wide/image.html.twig', 'embed/image'];
        // The path prototype-page really configures; `teaser` aliases to card, the explicit path wins.
        yield 'wide image teaser by configured path' => ['@ibexadesign/teaser/image/wide.html.twig', 'embed/image'];
        yield 'teaser still aliases to card' => ['@ibexadesign/teaser/news.html.twig', 'card/news'];
        foreach (FallbackLoader::VIEW_TYPE_ALIASES as $viewType => $target) {
            yield $viewType . ' default' => ['@ibexadesign/' . $viewType . '/unknown_type.html.twig', $target . '/default'];
        }
    }

    /**
     * @dataProvider aliases
     */
    public function testAliasedViewTypeResolvesToTheHelseTemplate(string $name, string $target): void
    {
        $loader = $this->fallbackLoader();

        self::assertTrue($loader->exists($name));
        self::assertSame('@ibexadesign/' . $target . '.html.twig', $loader->aliasTarget($name));
        $source = $loader->getSourceContext($name);
        self::assertSame(realpath(self::THEME . '/' . $target . '.html.twig'), realpath($source->getPath()));
        self::assertSame($name, $source->getName());
        // An alias is the design, not a gap: nothing to warn about.
        self::assertSame([], $this->logs);
    }

    /**
     * prototype-design-base's `recommendation.product` view names `recommendation/product_from_catalog.html.twig`, which no
     * design has; the product card is what it means.
     */
    public function testRecommendationProductFromCatalogIsTheProductCard(): void
    {
        $name = '@ibexadesign/recommendation/product_from_catalog.html.twig';
        self::assertSame('@ibexadesign/card/product.html.twig', $this->fallbackLoader()->aliasTarget($name));

        $source = $this->fallbackLoader()->getSourceContext($name);
        self::assertSame(realpath(self::THEME . '/card/product.html.twig'), realpath($source->getPath()));
        self::assertSame([], $this->logs);
    }

    public function testAliasTargetIgnoresTheEnabledFlagAndOtherNames(): void
    {
        $loader = $this->fallbackLoader();
        $loader->setEnabled(false);

        self::assertFalse($loader->exists('@ibexadesign/card_tall/article.html.twig'));
        self::assertSame('@ibexadesign/card/article.html.twig', $loader->aliasTarget('@ibexadesign/card_tall/article.html.twig'));
        self::assertNull($loader->aliasTarget('@ibexadesign/full/article.html.twig'));
        self::assertNull($loader->aliasTarget('@ibexadesign/card_tall.html.twig'));
        self::assertNull($loader->aliasTarget('@Other/card_tall/article.html.twig'));
        self::assertNull($this->fallbackLoader(new FilesystemLoader())->aliasTarget('@ibexadesign/card_tall/article.html.twig'));
    }

    public function testIgnoresOtherNamespaces(): void
    {
        $loader = $this->fallbackLoader();

        self::assertFalse($loader->exists('@AnythingElse/x.html.twig'));
        self::assertFalse($loader->exists('base.html.twig'));
        $this->expectException(LoaderError::class);
        $loader->getSourceContext('@AnythingElse/x.html.twig');
    }

    public function testNeverMapsFallbackTemplatesThemselves(): void
    {
        self::assertFalse($this->fallbackLoader()->exists('@ibexadesign/_fallback/missing.html.twig'));
    }

    public function testDoesNothingWhenTheActiveDesignHasNoFallbacks(): void
    {
        // E.g. the back office: its design does not include the Helse theme, so `_fallback/` does not resolve there.
        self::assertFalse($this->fallbackLoader(new FilesystemLoader())->exists('@ibexadesign/full/article.html.twig'));
    }

    public function testRealTemplatesWinInTheChain(): void
    {
        $chain = new ChainLoader([$this->designLoader(), $this->fallbackLoader()]);

        $source = $chain->getSourceContext('@ibexadesign/pagelayout.html.twig');

        self::assertSame(realpath(self::THEME . '/pagelayout.html.twig'), realpath($source->getPath()));
        self::assertSame([], $this->logs);
    }

    public function testLogsOneWarningPerName(): void
    {
        $loader = $this->fallbackLoader();

        foreach ([1, 2] as $_) {
            $loader->exists('@ibexadesign/full/article.html.twig');
            $loader->getCacheKey('@ibexadesign/full/article.html.twig');
            $loader->getSourceContext('@ibexadesign/full/article.html.twig');
        }
        $loader->exists('@ibexadesign/line/article.html.twig');

        self::assertCount(2, $this->logs);
        [$level, $message, $context] = $this->logs[0];
        self::assertSame('warning', $level);
        self::assertStringContainsString('helse.fallback', $message);
        self::assertSame('@ibexadesign/full/article.html.twig', $context['template']);
        self::assertSame('@ibexadesign/line/article.html.twig', $this->logs[1][2]['template']);
    }

    public function testCacheKeyIsPerRequestedName(): void
    {
        $loader = $this->fallbackLoader();

        self::assertNotSame(
            $loader->getCacheKey('@ibexadesign/full/article.html.twig'),
            $loader->getCacheKey('@ibexadesign/full/news.html.twig')
        );
        self::assertTrue($loader->isFresh('@ibexadesign/full/article.html.twig', time() + 1));
    }

    public function testRenderedFallbackKnowsTheRequestedName(): void
    {
        $twig = new Environment(new ChainLoader([$this->designLoader(), $this->fallbackLoader()]), ['cache' => false]);
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        // The `any` fallback is an editor's note (ruling R10); the visitor's branch is tested with the templates.
        $twig->addFunction(new TwigFunction('helse_is_editorial', static fn (): bool => true));

        $html = $twig->render('@ibexadesign/zone/zone.html.twig');

        self::assertStringContainsString('data-fallback-template="@ibexadesign/zone/zone.html.twig"', $html);
        self::assertStringContainsString('fallback.any', $html);
    }

    public function testRenderedPageFallbackExtendsThePagelayout(): void
    {
        $source = $this->fallbackLoader()->getSourceContext('@ibexadesign/security/register.html.twig');

        self::assertStringContainsString("{% extends '@ibexadesign/pagelayout.html.twig' %}", $source->getCode());
    }

    public function testCanBeDisabledAtRuntime(): void
    {
        $loader = $this->fallbackLoader();

        $loader->setEnabled(false);
        self::assertFalse($loader->exists('@ibexadesign/full/article.html.twig'));

        $loader->setEnabled(true);
        self::assertTrue($loader->exists('@ibexadesign/full/article.html.twig'));
    }

    public function testDisabledThroughConstructor(): void
    {
        $loader = new FallbackLoader($this->designLoader(), null, false);

        self::assertFalse($loader->exists('@ibexadesign/full/article.html.twig'));
    }
}
