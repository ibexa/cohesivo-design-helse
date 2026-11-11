<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Catalog;

use Ibexa\Contracts\Core\Container\ApiLoader\RepositoryConfigurationProviderInterface;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\ProductCatalog\CurrencyResolverInterface;
use Ibexa\Contracts\ProductCatalog\Values\CurrencyInterface;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause\BasePrice;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause\ProductName;
use Ibexa\DesignHelse\Catalog\PriceSort;
use Ibexa\DesignHelse\Catalog\PriceSortChoiceExtension;
use Ibexa\DesignHelse\Catalog\PriceSortListExtension;
use Ibexa\DesignHelse\SiteAccess\HelseDesign;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PriceSortTest extends TestCase
{
    private function priceSort(?string $engine): PriceSort
    {
        if ($engine === null) {
            return new PriceSort();
        }
        $repositories = $this->createStub(RepositoryConfigurationProviderInterface::class);
        $repositories->method('getRepositoryConfig')->willReturn(['search' => ['engine' => $engine]]);

        return new PriceSort($repositories);
    }

    private function helseDesign(bool $active): HelseDesign
    {
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('hasParameter')->willReturn(true);
        $config->method('getParameter')->willReturn($active ? 'helse' : 'standard');

        return new HelseDesign($config, ['helse' => ['helse'], 'standard' => ['standard']]);
    }

    /**
     * The stock ProductSortChoiceType's options, resolved with the extension on top.
     *
     * @return array<string, mixed>
     */
    private function sortOptions(bool $helse, ?\Throwable $currencyFails = null): array
    {
        $stock = ['name_asc' => new ProductName(SortClause::SORT_ASC)];
        $resolver = new OptionsResolver();
        $resolver->setDefaults([
            'choices' => $stock,
            'choice_value' => static fn (?SortClause $clause): ?string => $clause === null ? null : (array_search($clause, $stock) ?: null),
        ]);

        $currencies = $this->createStub(CurrencyResolverInterface::class);
        if ($currencyFails !== null) {
            $currencies->method('resolveCurrency')->willThrowException($currencyFails);
        } else {
            $currencies->method('resolveCurrency')->willReturn($this->createStub(CurrencyInterface::class));
        }
        (new PriceSortChoiceExtension($this->helseDesign($helse), $currencies))->configureOptions($resolver);

        return $resolver->resolve();
    }

    public function testOnlyTheLegacyEngineSortsInMemory(): void
    {
        self::assertTrue($this->priceSort('legacy')->inMemory());
        self::assertFalse($this->priceSort('solr')->inMemory());
        self::assertFalse($this->priceSort('elasticsearch')->inMemory());
        self::assertFalse($this->priceSort(null)->inMemory());
    }

    public function testAHelseSiteaccessGetsBothPriceSortsAfterTheStockOnes(): void
    {
        $options = $this->sortOptions(true);

        self::assertSame(['name_asc', PriceSort::ASC, PriceSort::DESC], array_keys($options['choices']));
        self::assertInstanceOf(BasePrice::class, $options['choices'][PriceSort::ASC]);
        self::assertSame(SortClause::SORT_DESC, $options['choices'][PriceSort::DESC]->getDirection());
    }

    public function testTheChoiceValuesNameThePriceSortsAndKeepTheStockOnes(): void
    {
        $options = $this->sortOptions(true);
        $value = $options['choice_value'];

        self::assertSame(PriceSort::ASC, $value($options['choices'][PriceSort::ASC]));
        self::assertSame(PriceSort::DESC, $value($options['choices'][PriceSort::DESC]));
        self::assertSame('name_asc', $value($options['choices']['name_asc']));
        self::assertNull($value(null));
    }

    public function testAnotherDesignOrNoCurrencyKeepsTheStockChoices(): void
    {
        self::assertSame(['name_asc'], array_keys($this->sortOptions(false)['choices']));
        self::assertSame(['name_asc'], array_keys($this->sortOptions(true, new \RuntimeException('no currency'))['choices']));
    }

    /**
     * @return object{sortClause: ?SortClause}
     */
    private function submitList(SortClause $clause, PriceSort $priceSort): object
    {
        $data = new class($clause) {
            public function __construct(public ?SortClause $sortClause)
            {
            }

            public function getSortClause(): ?SortClause
            {
                return $this->sortClause;
            }

            public function setSortClause(?SortClause $sortClause): void
            {
                $this->sortClause = $sortClause;
            }
        };
        $builder = Forms::createFormFactory()->createBuilder(FormType::class, $data, ['data_class' => null]);
        (new PriceSortListExtension($priceSort))->buildForm($builder, []);
        $builder->getForm()->submit([]);

        return $data;
    }

    public function testOnTheLegacyEngineAPriceSortIsKeptOutOfTheQuery(): void
    {
        $price = new BasePrice($this->createStub(CurrencyInterface::class));

        self::assertNull($this->submitList($price, $this->priceSort('legacy'))->sortClause);
        self::assertSame($price, $this->submitList($price, $this->priceSort('solr'))->sortClause);

        $name = new ProductName();
        self::assertSame($name, $this->submitList($name, $this->priceSort('legacy'))->sortClause);
    }
}
