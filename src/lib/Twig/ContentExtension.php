<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\LocationService;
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
     * @param ?object $imageExtension prototype-base's `Ibexa\Prototype\Bundle\Base\Templating\Twig\ImageExtension`, the
     *     implementation of `prototype_image_field_value()`. Typed loosely because the class is final, so a test can only
     *     stand in for it with another object that has `getImageFieldValue()`.
     * @param ?ContentService $contentService with $locationService, used by `helse_visible_content_ids()`; without them
     *     every id is kept
     */
    public function __construct(
        private readonly bool $hasSeo,
        private readonly ?object $seoRenderer = null,
        private readonly ?object $imageExtension = null,
        private readonly ?ContentService $contentService = null,
        private readonly ?LocationService $locationService = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_seo_meta', $this->seoMeta(...), ['is_safe' => ['html']]),
            new TwigFunction('helse_meta_description', $this->metaDescription(...)),
            new TwigFunction('helse_image_value', $this->imageValue(...)),
            new TwigFunction('helse_visible_content_ids', $this->visibleContentIds(...)),
        ];
    }

    /**
     * `prototype_image_field_value()`, or null when an image asset field points to content that is gone (trashed,
     * deleted) or that the current user may not read. prototype-base loads the asset's content, which throws in those
     * cases, and a card or hero image must never take the whole page down: the template shows its placeholder instead.
     * Every other error (unknown field, unsupported field type) still throws, because it is a template bug.
     */
    public function imageValue(?Content $content, string $fieldIdentifier, string $alias = 'original'): ?object
    {
        if ($content === null || $this->imageExtension === null) {
            return null;
        }

        try {
            return $this->imageExtension->getImageFieldValue($content, $fieldIdentifier, $alias);
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }

    /**
     * The ids of the given content that can be shown as a linked card: not hidden, with a main location that is not
     * hidden or invisible (hidden by an ancestor), and readable by the current user. Core's relation providers only
     * rule out trashed and forbidden targets, and the view controller renders a hidden one as a card that links
     * to a 404. The order is kept.
     *
     * @param iterable<int> $contentIds
     *
     * @return list<int>
     */
    public function visibleContentIds(iterable $contentIds): array
    {
        $ids = [];
        foreach ($contentIds as $id) {
            $ids[] = (int) $id;
        }
        if ($this->contentService === null || $this->locationService === null) {
            return $ids;
        }

        return array_values(array_filter($ids, function (int $id): bool {
            try {
                $info = $this->contentService->loadContentInfo($id);
                if ($info->isHidden || $info->mainLocationId === null) {
                    return false;
                }
                $location = $this->locationService->loadLocation($info->mainLocationId);

                return !$location->hidden && !$location->invisible;
            } catch (NotFoundException|UnauthorizedException) {
                return false;
            }
        }));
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
