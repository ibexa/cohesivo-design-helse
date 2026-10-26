<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Commerce;

/**
 * One row of the product specification table.
 */
final readonly class SpecRow
{
    public const string KIND_BOOL = 'bool';
    public const string KIND_NUMBER = 'number';
    public const string KIND_TEXT = 'text';
    public const string KIND_EMPTY = 'empty';

    /**
     * @param string $kind `bool`, `number`, `text` or `empty`
     * @param ?string $value formatted; `'1'` or `'0'` for `bool`, null for `empty`
     */
    public function __construct(
        public string $name,
        public string $kind,
        public ?string $value = null,
    ) {
    }
}
