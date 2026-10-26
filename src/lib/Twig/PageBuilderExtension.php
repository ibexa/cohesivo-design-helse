<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Page Builder helpers for the block and layout templates.
 */
final class PageBuilderExtension extends AbstractExtension
{
    /** The properties an editor's block style may set: spacing, colour and text, never layout or positioning. */
    private const array ALLOWED_PROPERTIES = [
        'background-color', 'border-radius', 'color', 'font-weight', 'letter-spacing',
        'margin', 'margin-bottom', 'margin-left', 'margin-right', 'margin-top',
        'max-width', 'min-height', 'opacity',
        'padding', 'padding-bottom', 'padding-left', 'padding-right', 'padding-top',
        'text-align', 'text-transform',
    ];

    private const string SAFE_VALUE = '/^[-#a-zA-Z0-9 .,%()\/]+$/D';
    private const int MAX_VALUE_LENGTH = 120;

    /**
     * @param ?LocationService $locationService used by `helse_locations_from_ids()`; without it there are no locations
     * @param ?ContentService $contentService used by `helse_content_from_id()`; without it (or without the location
     *     service) there is no content
     */
    public function __construct(
        private readonly ?LocationService $locationService = null,
        private readonly ?ContentService $contentService = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_block_style', $this->blockStyle(...)),
            new TwigFunction('helse_locations_from_ids', $this->locationsFromIds(...)),
            new TwigFunction('helse_content_from_id', $this->contentFromId(...)),
        ];
    }

    /**
     * Reduces a block's `block_style` to the declarations that are safe to print in a `style` attribute.
     *
     * Page Builder hands the template the style compiled to CSS (`#block-22 { padding: 2rem }`) while a hand-written
     * value is a bare declaration list, so every rule body is read, or the whole string when there is no rule. This is
     * the Twig port of the headless app's `parseBlockStyle` (BlockView.tsx), so a block looks the same on both
     * front ends: a property outside the allow-list, a value with characters beyond `[-#a-zA-Z0-9 .,%()/]`, a value
     * over 120 characters or one containing `url(` is dropped. The result is escaped by the template's autoescaping.
     */
    public function blockStyle(?string $css): string
    {
        if ($css === null || trim($css) === '') {
            return '';
        }

        $bodies = preg_match_all('/\{([^{}]*)\}/', $css, $matches) > 0 ? $matches[1] : [$css];

        $declarations = [];
        foreach ($bodies as $body) {
            foreach (explode(';', $body) as $declaration) {
                $separator = strpos($declaration, ':');
                if ($separator === false || $separator === 0) {
                    continue;
                }

                $property = strtolower(trim(substr($declaration, 0, $separator)));
                $value = trim(substr($declaration, $separator + 1));

                if (!in_array($property, self::ALLOWED_PROPERTIES, true)
                    || $value === ''
                    || mb_strlen($value) > self::MAX_VALUE_LENGTH
                    || str_contains(strtolower($value), 'url(')
                    || preg_match(self::SAFE_VALUE, $value) !== 1
                ) {
                    continue;
                }

                $declarations[$property] = $value;
            }
        }

        return implode('; ', array_map(static fn (string $property, string $value): string => $property . ': ' . $value, array_keys($declarations), $declarations));
    }

    /**
     * The locations a Page Builder attribute points to, in the editor's order, as far as the visitor can see them.
     *
     * Block attributes name content by id and say nothing about it afterwards: the item may have been deleted, hidden
     * (itself or through an ancestor) or be out of the visitor's reach. Such an id is left out instead of failing, so
     * a block shows what is left and never takes the page down. Accepts a comma-joined id string (the raw stored
     * value), a list of ids, or null; anything that is not a number is skipped.
     *
     * @param string|iterable<int|string>|null $ids
     *
     * @return list<Location>
     */
    public function locationsFromIds(string|iterable|null $ids): array
    {
        if ($ids === null || $this->locationService === null) {
            return [];
        }

        $locations = [];
        foreach (is_string($ids) ? explode(',', $ids) : $ids as $id) {
            $id = is_string($id) ? trim($id) : $id;
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                continue;
            }

            try {
                $location = $this->locationService->loadLocation((int)$id);
            } catch (NotFoundException|UnauthorizedException) {
                continue;
            }

            if (!$location->hidden && !$location->invisible) {
                $locations[] = $location;
            }
        }

        return $locations;
    }

    /**
     * The content an `embed` attribute (a content id) points to, or null when the visitor should not see it.
     *
     * Same rule as {@see self::locationsFromIds()}: deleted, forbidden, without a main location, or hidden (itself or
     * through an ancestor) means null, so the block shows nothing instead of failing. The content comes from its main
     * location, so it carries the siteaccess's prioritised languages like the content of every listed location does.
     */
    public function contentFromId(int|string|null $id): ?Content
    {
        if ($this->contentService === null || $this->locationService === null) {
            return null;
        }

        $id = is_string($id) ? trim($id) : $id;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }

        try {
            $mainLocationId = $this->contentService->loadContentInfo((int)$id)->mainLocationId;
            if ($mainLocationId === null) {
                return null;
            }

            $location = $this->locationService->loadLocation($mainLocationId);
            if ($location->hidden || $location->invisible) {
                return null;
            }

            return $location->getContent();
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }
}
