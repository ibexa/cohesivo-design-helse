<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Styleguide;

/**
 * What the styleguide documents: every custom property the Helse token layer emits, grouped by section.
 *
 * Only names live here, never values: the page reads each value from the browser with getComputedStyle, so a
 * recoloured site (generator variables) or the dark scheme shows what is really painted. The SCSS stays the
 * source of truth for the names; `TokenCatalogueTest` parses `scss/tokens/` and fails when the two drift in
 * either direction, so a new token cannot ship undocumented and the page cannot show one that no longer exists.
 */
final class TokenCatalogue
{
    /** @var array<string, list<string>> scale name => steps */
    private const SCALES = [
        'brand' => ['50', '100', '200', '300', '400', '500', '600', '700', '800', '900'],
        'accent' => ['100', '200', '300', '400', '500', '600', '700'],
        'ink' => ['900', '800', '700', '500', '400', '300', '200'],
    ];

    private const SEMANTIC = [
        'background', 'surface', 'surface-muted', 'surface-dark', 'surface-highlight',
        'foreground', 'muted-foreground', 'muted-foreground-on-muted', 'on-dark', 'quote-foreground',
        'primary', 'primary-hover', 'primary-foreground', 'primary-text',
        'accent', 'accent-foreground', 'accent-on-tint', 'accent-on-tint-hover',
        'brand-on-tint', 'ink-on-tint', 'link', 'link-hover',
        'border', 'border-strong', 'ring',
        'logo-cyan', 'logo-blue', 'logo-wordmark',
    ];

    private const STATE = ['success-500', 'success-100', 'danger-500', 'danger-100', 'warning-500', 'warning'];

    private const FONTS = ['font-sans', 'font-serif'];

    /**
     * Type scale: size token suffix => [leading?, tracking?].
     * The leading and tracking tokens exist only for some sizes; this mirrors _type.scss. Sample texts are
     * translated, so they live in the template where the translation gate can see them.
     *
     * @var array<string, array{bool, bool}>
     */
    private const TYPE = [
        'display' => [true, true],
        'h1' => [true, true],
        'h2' => [true, true],
        'h3' => [true, false],
        'lead' => [true, false],
        'body' => [true, false],
        'small' => [true, false],
        'eyebrow' => [true, true],
        'h4' => [false, false],
        'lg' => [true, false],
        'button-md' => [false, false],
        'button-lg' => [false, false],
        'nav' => [false, false],
        'nav-mobile' => [false, false],
        'pill' => [false, false],
        'wordmark-header' => [false, false],
    ];

    /** Component dimensions that are not on the space grid; shown with the spacing tokens, as a name and a value. */
    private const COMPONENT_SIZES = [
        'header-height', 'logo-mark-header', 'dropdown-width', 'drawer-max-width', 'measure-title', 'measure-note',
        'media-max-height', 'fallback-embed-max-width', 'fallback-media-min-height',
    ];

    private const RADII = ['xs', 'sm', 'md', 'lg', 'xl', '2xl', 'full'];

    private const SHADOWS = ['sm', 'md', 'lg', 'glow'];

    private const SPACE = [
        '0-5', '1', '1-5', '2', '2-5', '3', '3-5', '4', '5', '6', '7', '8', '9', '10', '12', '14', '16', '20', '24', '28',
    ];

    /**
     * Must equal the `sizes` map in components/icon.html.twig; IconCatalogueTest checks it.
     *
     * @var list<string>
     */
    private const ICONS = [
        'search', 'chevron-down', 'chevron-right', 'menu', 'close', 'sun', 'moon', 'bookmark',
        'linkedin', 'instagram', 'facebook', 'x', 'article', 'blog', 'news', 'person', 'mail', 'phone',
        'job', 'store', 'product', 'pdf', 'default', 'image-placeholder', 'download', 'arrow-right', 'folder', 'copy',
        'cart', 'user', 'plus', 'minus', 'trash', 'check', 'bookmark-filled', 'link', 'share', 'whatsapp', 'print', 'csv',
    ];

    /** @return array<string, list<string>> scale name => custom property names (`--brand-500`) */
    public static function scales(): array
    {
        $scales = [];
        foreach (self::SCALES as $scale => $steps) {
            $scales[$scale] = array_map(static fn (string $step): string => sprintf('--%s-%s', $scale, $step), $steps);
        }

        return $scales;
    }

    /** @return list<string> */
    public static function semantic(): array
    {
        return self::prefixed('', self::SEMANTIC);
    }

    /** @return list<string> */
    public static function state(): array
    {
        return self::prefixed('', self::STATE);
    }

    /** @return list<string> */
    public static function fonts(): array
    {
        return self::prefixed('', self::FONTS);
    }

    /**
     * @return list<array{size: string, leading: ?string, tracking: ?string}>
     */
    public static function typeScale(): array
    {
        $rows = [];
        foreach (self::TYPE as $name => [$leading, $tracking]) {
            $rows[] = [
                'size' => '--text-' . $name,
                'leading' => $leading ? '--leading-' . $name : null,
                'tracking' => $tracking ? '--tracking-' . $name : null,
            ];
        }

        return $rows;
    }

    /** @return list<string> */
    public static function radii(): array
    {
        return self::prefixed('radius-', self::RADII);
    }

    /** @return list<string> */
    public static function shadows(): array
    {
        return self::prefixed('shadow-', self::SHADOWS);
    }

    /** @return list<string> */
    public static function space(): array
    {
        return self::prefixed('space-', self::SPACE);
    }

    /** @return list<string> */
    public static function sizes(): array
    {
        return self::prefixed('', self::COMPONENT_SIZES);
    }

    /** @return list<string> */
    public static function icons(): array
    {
        return self::ICONS;
    }

    /** @return list<string> every documented custom property, sorted, for the drift test */
    public static function allTokens(): array
    {
        $names = [...self::semantic(), ...self::state(), ...self::fonts(), ...self::radii(), ...self::shadows(), ...self::space(), ...self::sizes()];
        foreach (self::scales() as $scale) {
            $names = [...$names, ...$scale];
        }
        foreach (self::typeScale() as $row) {
            $names = [...$names, ...array_values(array_filter([$row['size'], $row['leading'], $row['tracking']]))];
        }
        sort($names);

        return $names;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private static function prefixed(string $prefix, array $names): array
    {
        return array_map(static fn (string $name): string => '--' . $prefix . $name, $names);
    }
}
