<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Exposes install-time capabilities so templates can degrade gracefully when optional bundles are absent.
 */
final class HelseExtension extends AbstractExtension
{
    public function __construct(
        private readonly bool $hasStorefront,
        private readonly bool $hasWishlist,
        private readonly string $logoSource = 'svg',
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_has_storefront', fn (): bool => $this->hasStorefront),
            new TwigFunction('helse_has_wishlist', fn (): bool => $this->hasWishlist),
            new TwigFunction('helse_logo_source', fn (): string => $this->logoSource),
        ];
    }
}
