<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Coverage;

/**
 * A template name some piece of configuration points at, and where that configuration lives
 * (`content_view.full.article`, `block.collection.default`, `layout.homepage`, `pagelayout`, …).
 */
final readonly class TemplateReference
{
    public function __construct(
        public string $template,
        public string $source,
    ) {
    }
}
