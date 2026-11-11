<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\DesignHelse\Twig\RichTextExtension;
use PHPUnit\Framework\TestCase;

final class RichTextExtensionTest extends TestCase
{
    public function testConfigAndAttributeElementsAreDroppedAndTheTextKept(): void
    {
        $xml = '<p>Before</p><ezembed><ezconfig><ezvalue key="size">medium</ezvalue></ezconfig></ezembed><ezattribute key="a">x</ezattribute><ezattribute key="b"/><p>After</p>';

        self::assertSame('<p>Before</p><ezembed> </ezembed>  <p>After</p>', RichTextExtension::withoutConfig($xml));
    }
}
