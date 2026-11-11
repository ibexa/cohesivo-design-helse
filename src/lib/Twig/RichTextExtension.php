<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * `helse_richtext_without_config`: a rich text's stored XML without its `<ezconfig>` and `<ezattribute>` elements,
 * the settings of embeds and custom tags (`medium`, an alignment, a video id). Their text is not the reader's: a plain
 * text reading of the XML (the card snippet, the search suggestions) drops them before stripping the tags.
 */
final class RichTextExtension extends AbstractExtension
{
    public const string CONFIG_ELEMENT = '#<(ezconfig|ezattribute)\b[^>]*>.*?</\1>|<(?:ezconfig|ezattribute)\b[^>]*/>#s';

    public function getFilters(): array
    {
        return [
            new TwigFilter('helse_richtext_without_config', self::withoutConfig(...)),
        ];
    }

    public static function withoutConfig(string $xml): string
    {
        return (string)preg_replace(self::CONFIG_ELEMENT, ' ', $xml);
    }
}
