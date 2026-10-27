<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Commerce;

use Ibexa\DesignHelse\Commerce\ProductTypeLabel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Translator;

final class ProductTypeLabelTest extends TestCase
{
    private function translator(): Translator
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new \Symfony\Component\Translation\Loader\ArrayLoader());
        $translator->addResource('array', [
            'producttype.vitamins' => 'Vitamins (translated)',
            'eyebrow.productDefault' => 'Product',
        ], 'en', 'helse');

        return $translator;
    }

    public function testTheTypeNameWinsWhenItIsNotEmpty(): void
    {
        self::assertSame('Supplements', ProductTypeLabel::for('Supplements', 'vitamins', $this->translator()));
    }

    public function testAnEmptyNameUsesTheKeyTheCatalogueHas(): void
    {
        self::assertSame('Vitamins (translated)', ProductTypeLabel::for('', 'vitamins', $this->translator()));
        self::assertSame('Vitamins (translated)', ProductTypeLabel::for(null, 'vitamins', $this->translator()));
    }

    public function testAnUnknownIdentifierFallsBackToTheTranslatedDefault(): void
    {
        self::assertSame('Product', ProductTypeLabel::for(null, 'skin_care_product', $this->translator()));
    }
}
