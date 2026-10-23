<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions for rendering content: head metadata here, more content helpers in later tasks.
 */
final class ContentExtension extends AbstractExtension
{
    /**
     * Fields that may hold a page summary, in order of preference. The `ibexa_seo` field is left out on purpose:
     * its tags (description included) are rendered by `helse_seo_meta()`.
     */
    private const array DESCRIPTION_FIELDS = ['seo_description', 'intro'];

    /**
     * @param ?object $seoRenderer `Ibexa\Bundle\Seo\Templating\Twig\Functions\SeoRenderer`, null when ibexa/seo is not
     *     installed. Typed loosely because that class is not a dependency of this package.
     */
    public function __construct(
        private readonly bool $hasSeo,
        private readonly ?object $seoRenderer = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_seo_meta', $this->seoMeta(...), ['is_safe' => ['html']]),
            new TwigFunction('helse_meta_description', $this->metaDescription(...)),
        ];
    }

    /**
     * Meta tags from the `ibexa_seo` field, or '' when SEO is not installed or there is nothing to render.
     */
    public function seoMeta(?Content $content): string
    {
        if (!$this->hasSeo || $this->seoRenderer === null || $content === null) {
            return '';
        }

        // The SEO bundle prints its own (often empty) <title>; the head owns the title, and a second one is invalid HTML.
        return (string) preg_replace('#<title>.*?</title>\s*#is', '', $this->seoRenderer->renderSeoFields($content));
    }

    /**
     * The content's own summary as plain text ('' when it has none), so the template can fall back to the site
     * description.
     */
    public function metaDescription(?Content $content): string
    {
        if ($content === null) {
            return '';
        }
        foreach (self::DESCRIPTION_FIELDS as $identifier) {
            $text = $this->plainText($content->getField($identifier)?->value);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    private function plainText(mixed $value): string
    {
        // Rich text keeps its DOM in `xml`; other text field types print their text when cast.
        if (is_object($value) && property_exists($value, 'xml') && $value->xml instanceof \DOMDocument) {
            $raw = (string) $value->xml->textContent;
        } elseif ($value instanceof \Stringable || is_string($value)) {
            $raw = (string) $value;
        } else {
            return '';
        }

        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($raw)));
    }
}
