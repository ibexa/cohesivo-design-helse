<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Commerce;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The product type as a card eyebrow, the saved list rows and the product hero show it: one rule for all of them.
 */
final class ProductTypeLabel
{
    private const string DOMAIN = 'helse';

    /**
     * The type's name when it is not empty, else the `producttype.<identifier>` label when the catalogue has it, else
     * the translated `eyebrow.productDefault`.
     */
    public static function for(?string $typeName, string $identifier, TranslatorInterface $translator): string
    {
        if ($typeName !== null && trim($typeName) !== '') {
            return $typeName;
        }
        $key = 'producttype.' . $identifier;
        $label = $translator->trans($key, [], self::DOMAIN);

        return $label !== $key ? $label : $translator->trans('eyebrow.productDefault', [], self::DOMAIN);
    }
}
