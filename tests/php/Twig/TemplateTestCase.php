<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\DesignHelse\Twig\PageBuilderExtension;
use Ibexa\DesignHelse\Twig\RichTextExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Shared harness for rendering Helse Twig templates without an Cohesivo kernel.
 *
 * Loader: namespace `ibexadesign` resolves `views/themes/helse_commerce` first, then `views/themes/helse`,
 * mirroring the design fallback order Cohesivo applies at runtime.
 *
 * Translator: IdentityTranslator, so `'some.key'|trans` renders the key itself; assert on keys, not English.
 *
 * Extra templates: `$templates` (name => source) are served before the filesystem, so a test can render an
 * ad-hoc child such as `{% extends '@ibexadesign/pagelayout.html.twig' %}…` under any name.
 *
 * Globals (overridable through `$context`):
 *  - app: `app.request.locale` = 'en', `app.request.uri` = 'https://example.test/en/listing',
 *    `app.request.hasPreviousSession()` false (so the pagelayout reads no flashes), `app.flashes` empty
 *  - ibexa: `ibexa.configResolver` = {@see self::configResolver()} with no parameters (tests override the whole
 *    `ibexa` global through `$context`). There is no `ibexa.rootLocation`: the themes read `helse_root_location()`
 *
 * Stubs (all HTML-safe, each overridable through `$functions`):
 *  - path/url/ibexa_url/ibexa_path: return the route name, `?` and the sorted params as a query string;
 *    given an object instead of a route name (a Location), or a `location` object param (the URL alias route),
 *    they return `/location/<id>`
 *  - ibexa_content_name: returns the `name` property of the given object (the `name` option of a {@see FakeContent})
 *  - content fields, read from a {@see FakeContent}:
 *    ibexa_render_field returns the field's `html`, or `<field:<identifier>>`; ibexa_field the field itself;
 *    ibexa_field_value its `value`;
 *    ibexa_field_name the identifier humanised (`Body text`); ibexa_field_is_empty its `empty` flag (given the field object or its identifier, as in Cohesivo); ibexa_has_field whether it exists;
 *    prototype_image_field_value and helse_image_value
 *    `{uri: '/img/<identifier>/<alias>', alternativeText: 'alt', width: 800, height: 600}`;
 *    prototype_content_field_identifier_first_filled_image_or_asset the first non-empty image/image asset field.
 *    As in Cohesivo, all but ibexa_has_field throw for a field the FakeContent does not declare, so a template that
 *    reads a field without probing it fails here instead of on a real site. Other objects (stdClass doubles of
 *    older tests) have no fields and get lenient answers: empty, null, `<field:<identifier>>`
 *  - helse_visible_content_ids: all ids (tests override it to hide some)
 *  - ibexa_route: the route name, `?` and the sorted params without the content object, like path()
 *  - filters format_date/format_datetime: the date as ISO `Y-m-d` (the intl-extra arguments, named ones included, are accepted and ignored);
 *    format_number/country_name: the real intl-extra ones; ibexa_richtext_to_html5: returns its argument as HTML
 *  - controller: returns ['controller' => FQCN::action, 'params' => [...]] so a `render` override can inspect it
 *  - asset: returns its argument; render/encore_entry_*_tags: return ''
 *  - any `prototype_*` function: returns ''
 *  - helse_block_style: the real {@see PageBuilderExtension}
 *  - is_granted: false (an anonymous visitor)
 *  - helse_is_editorial: true (see the stub); override it with false for the visitor's view
 *  - helse_has_storefront/helse_has_wishlist/helse_has_account_wishlist: false; helse_route_exists: true; helse_logo_source: 'svg'; helse_siteaccess_path: identity;
 *    helse_project_information: no e-mail, no legal links; helse_root_location: an object with id 2 (tests pass
 *    `static fn () => null` for a visitor who cannot read the site root); helse_root_name: null (no root name, so
 *    the title falls back to the key); helse_language_links: no links (no switcher); any other `helse_*`: ''
 */
abstract class TemplateTestCase extends TestCase
{
    /**
     * Stand-in for Cohesivo's ConfigResolver as exposed by `ibexa.configResolver`: getParameter()/hasParameter() over a
     * flat `name => value` map.
     *
     * @param array<string, mixed> $parameters
     */
    protected static function configResolver(array $parameters = []): object
    {
        return new class($parameters) {
            /** @param array<string, mixed> $parameters */
            public function __construct(private readonly array $parameters)
            {
            }

            public function hasParameter(string $name): bool
            {
                return array_key_exists($name, $this->parameters);
            }

            public function getParameter(string $name): mixed
            {
                return $this->parameters[$name];
            }
        };
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions Twig function name => callable, replacing the default stub
     * @param array<string, string> $templates extra template name => Twig source, resolved before the filesystem
     */
    protected function render(string $template, array $context = [], array $functions = [], array $templates = []): string
    {
        $base = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes';
        $filesystem = new FilesystemLoader();
        $filesystem->addPath($base . '/helse_commerce', 'ibexadesign');
        $filesystem->addPath($base . '/helse', 'ibexadesign');
        $loader = new ChainLoader([new ArrayLoader($templates), $filesystem]);

        // A test that describes the request as a plain object gets the one method the controller-page frames call.
        if (($context['app'] ?? null) instanceof \stdClass && ($context['app']->request ?? null) instanceof \stdClass) {
            $context['app']->request = FakeRequest::from($context['app']->request);
        }

        $twig = new Environment($loader, ['strict_variables' => true, 'cache' => false]);
        $twig->addExtension(new TranslationExtension($this->translator()));
        // Real, not stubbed: block templates must be tested against the actual style allow-list.
        $twig->addExtension(new PageBuilderExtension());
        $twig->addExtension(new RichTextExtension());
        $request = new class() {
            public string $locale = 'en';

            public string $baseUrl = '';

            public string $pathInfo = '/en/listing';

            public string $uri = 'https://example.test/en/listing';

            public function hasPreviousSession(): bool
            {
                return false;
            }
        };
        $twig->addGlobal('app', (object)['request' => $request, 'flashes' => []]);
        $twig->addGlobal('ibexa', (object)['configResolver' => self::configResolver()]);

        $route = static fn (string|object $name = '', array $params = []): string => match (true) {
            is_object($name) => '/location/' . $name->id,
            is_object($params['location'] ?? null) => '/location/' . $params['location']->id,
            default => $name . '?' . http_build_query($params),
        };
        $image = static function (object $content, string $identifier, string $alias = 'original'): object {
            self::field($content, $identifier);

            return (object)['uri' => '/img/' . $identifier . '/' . $alias, 'alternativeText' => 'alt', 'width' => 800, 'height' => 600];
        };
        $stubs = [
            'path' => $route,
            'url' => $route,
            'ibexa_url' => $route,
            'ibexa_path' => $route,
            'ibexa_route' => static fn (string $name, array $params = []): string => $name . '?' . http_build_query(array_diff_key($params, ['content' => 1])),
            'helse_visible_content_ids' => static fn (iterable $ids): array => is_array($ids) ? $ids : iterator_to_array($ids),
            'ibexa_content_name' => static fn (object $content): string => (string)($content->name ?? ''),
            'asset' => static fn (string $p = ''): string => $p,
            'render' => static fn (): string => '',
            // HTTP cache tagging prints nothing; block tests that check the tags pass their own recording stubs.
            'ibexa_http_cache_tag_relation_ids' => static fn (): string => '',
            'ibexa_http_cache_tag_relation_location_ids' => static fn (): string => '',
            'controller' => static fn (string $controller, array $params = []): array => ['controller' => $controller, 'params' => $params],
            'encore_entry_link_tags' => static fn (): string => '',
            'encore_entry_script_tags' => static fn (): string => '',
            'helse_has_storefront' => static fn (): bool => false,
            'helse_has_wishlist' => static fn (): bool => false,
            'helse_has_account_wishlist' => static fn (): bool => false,
            // The real label, so a card shows what the saved-list rows show.
            'helse_product_type_label' => fn (object $summary): string => \Ibexa\DesignHelse\Commerce\ProductTypeLabel::for($summary->typeName, $summary->typeIdentifier, $this->translator()),
            'helse_route_exists' => static fn (string $name): bool => true,
            'helse_is_portal' => static fn (): bool => false,
            // Editorial by default, so the editor-only notes (the block and any fallbacks) render in the tests that
            // are about something else; a test of the visitor branch passes `['helse_is_editorial' => fn () => false]`.
            'helse_is_editorial' => static fn (): bool => true,
            // Symfony's security check, compiled into the helse_commerce header actions; nobody is signed in.
            'is_granted' => static fn (): bool => false,
            'helse_logo_source' => static fn (): string => 'svg',
            'helse_siteaccess_path' => static fn (string $path): string => $path,
            'helse_project_information' => static fn (): array => ['email' => null, 'legal' => []],
            'helse_root_location' => static fn (): object => (object)['id' => 2],
            'helse_root_name' => static fn (): ?string => null,
            'helse_language_links' => static fn (?object $location = null): array => [],
            'ibexa_render_field' => static fn (object $content, string $identifier, array $params = []): string => self::field($content, $identifier)?->html
                ?? '<field:' . $identifier . '>',
            'ibexa_field' => static fn (object $content, string $identifier): ?object => self::field($content, $identifier),
            'ibexa_field_value' => static fn (object $content, string $identifier): mixed => self::field($content, $identifier)?->value,
            'ibexa_field_is_empty' => static fn (object $content, string|object $field): bool => self::field($content, is_object($field) ? $field->fieldDefIdentifier : $field)?->empty ?? true,
            'ibexa_field_name' => static fn (object $content, string $identifier): string => ucfirst(str_replace('_', ' ', $identifier)),
            'ibexa_has_field' => static fn (object $content, string $identifier): bool => $content instanceof FakeContent && $content->getField($identifier) !== null,
            'prototype_image_field_value' => $image,
            'helse_image_value' => static fn (?object $content, string $identifier, string $alias = 'original'): ?object => $content === null ? null : $image($content, $identifier, $alias),
            'prototype_content_field_identifier_first_filled_image_or_asset' => static function (object $content): ?string {
                foreach ($content instanceof FakeContent ? $content->fieldsByLanguage : [] as $identifier => $field) {
                    if (in_array($field->fieldTypeIdentifier, ['ibexa_image', 'ibexa_image_asset'], true) && !$field->empty) {
                        return $identifier;
                    }
                }

                return null;
            },
        ];

        foreach ($functions + $stubs as $name => $callable) {
            $twig->addFunction(new TwigFunction($name, $callable, ['is_safe' => ['html']]));
        }

        $isoDate = static fn (\DateTimeInterface|string|int|null $date, mixed $dateFormat = null, mixed $timeFormat = null, mixed $pattern = null, mixed $timezone = null, mixed $calendar = null, mixed $locale = null): string => $date === null
            ? ''
            : ($date instanceof \DateTimeInterface ? $date : new \DateTimeImmutable(is_int($date) ? '@' . $date : $date))->format('Y-m-d');
        $twig->addFilter(new TwigFilter('format_date', $isoDate));
        $twig->addFilter(new TwigFilter('format_datetime', $isoDate));
        $twig->addFilter(new TwigFilter('ibexa_richtext_to_html5', static fn (mixed $xml): string => (string)$xml, ['is_safe' => ['html']]));
        $intl = new IntlExtension();
        $twig->addFilter(new TwigFilter('format_number', static fn (mixed $number, array $attrs = []): string => $intl->formatNumber($number, $attrs)));
        $twig->addFilter(new TwigFilter('country_name', static fn (?string $country): string => $intl->getCountryName($country)));

        $twig->registerUndefinedFunctionCallback(
            static fn (string $name): TwigFunction|false => str_starts_with($name, 'prototype_') || str_starts_with($name, 'helse_')
                ? new TwigFunction($name, static fn (): string => '', ['is_safe' => ['html']])
                : false
        );

        $this->configureTwig($twig);

        return $twig->render($template, $context);
    }

    /**
     * The translator behind `|trans`; a test that must see substituted parameters overrides it.
     */
    protected function translator(): TranslatorInterface
    {
        return new IdentityTranslator();
    }

    /**
     * Hook for a test case that needs more of Twig than the stubs (the form extension, say). Runs after the stubs
     * are registered; the loader is a ChainLoader, so further loaders can be added to it.
     */
    protected function configureTwig(Environment $twig): void
    {
    }

    /**
     * The FakeContent's field, throwing like Cohesivo when the content type has no such field; null for other objects.
     */
    private static function field(object $content, string $identifier): ?object
    {
        if (!$content instanceof FakeContent) {
            return null;
        }

        return $content->getField($identifier) ?? throw new \InvalidArgumentException(sprintf(
            "Field '%s' does not exist on the %s FakeContent; probe it with ibexa_has_field() first",
            $identifier,
            $content->contentType->identifier,
        ));
    }
}
