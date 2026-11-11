<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Catalog;

use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Money\Currencies\ISOCurrencies;
use Money\Formatter\DecimalMoneyFormatter;
use Money\Money;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The prices of a catalog listing, as the cards show them ($priceOf: ProductExtension::contentMoney()), for what the
 * search engine cannot do on its own: sort by price on the legacy engine, and the price filter's bounds (the slider's
 * track and the inputs' placeholders).
 *
 * Both load every product the query matches, so they stop at {@see self::MAX_PRODUCTS}: above it they answer null and
 * the listing stays as the search engine gave it (unsorted, no bounds). The matches are counted first, so a catalog
 * above the cap costs one count, not a load of every product.
 */
final class CatalogPrices
{
    public const int MAX_PRODUCTS = 500;

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly SearchService $searchService,
        /** @var \Closure(Content): ?Money */
        private readonly \Closure $priceOf,
        ?LoggerInterface $logger = null,
        private readonly int $maxProducts = self::MAX_PRODUCTS,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * The content the query matches, by the price shown on its card; products without a price last, in search order.
     *
     * @return list<Content>|null
     */
    public function sorted(Query $query, bool $descending): ?array
    {
        $priced = $this->priced($query);
        if ($priced === null) {
            return null;
        }

        $order = array_keys($priced);
        usort($order, static function (int $a, int $b) use ($priced, $descending): int {
            [, $left] = $priced[$a];
            [, $right] = $priced[$b];
            if ($left === null || $right === null) {
                return [$left === null, $a] <=> [$right === null, $b];
            }
            $compare = $descending ? $right->compare($left) : $left->compare($right);

            return $compare !== 0 ? $compare : $a <=> $b;
        });

        return array_map(static fn (int $index): Content => $priced[$index][0], $order);
    }

    /**
     * The lowest and highest card price of the products the query matches, in whole units (rounded down and up); null
     * when fewer than two prices differ.
     *
     * @return array{min: int, max: int}|null
     */
    public function bounds(Query $query): ?array
    {
        $formatter = new DecimalMoneyFormatter(new ISOCurrencies());
        $amounts = [];
        foreach ($this->priced($query) ?? [] as [, $money]) {
            if ($money !== null) {
                $amounts[] = (float)$formatter->format($money);
            }
        }
        if ($amounts === []) {
            return null;
        }

        $min = (int)floor(min($amounts));
        $max = (int)ceil(max($amounts));

        return $max > $min ? ['min' => $min, 'max' => $max] : null;
    }

    /**
     * @return list<array{Content, ?Money}>|null
     */
    private function priced(Query $query): ?array
    {
        $count = clone $query;
        $count->offset = 0;
        $count->limit = 0;
        $count->performCount = true;
        $all = clone $query;
        $all->offset = 0;
        $all->limit = $this->maxProducts + 1;
        $all->performCount = false;

        try {
            if (($this->searchService->findContent($count)->totalCount ?? 0) > $this->maxProducts) {
                $this->logger->warning('Catalog prices: more than {max} products, the listing is not sorted or bounded by price.', ['max' => $this->maxProducts]);

                return null;
            }
            // A search engine that did not count (null) is capped below, by the load itself.
            $hits = $this->searchService->findContent($all)->searchHits;
        } catch (\Throwable $e) {
            $this->logger->error('Catalog prices: the listing could not be searched: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return null;
        }
        if (count($hits) > $this->maxProducts) {
            $this->logger->warning('Catalog prices: more than {max} products, the listing is not sorted or bounded by price.', ['max' => $this->maxProducts]);

            return null;
        }

        $priced = [];
        foreach ($hits as $hit) {
            $content = $hit->valueObject;
            if (!$content instanceof Content) {
                continue;
            }
            try {
                $priced[] = [$content, ($this->priceOf)($content)];
            } catch (\Throwable $e) {
                $this->logger->error('Catalog prices: content {id} has no price: {message}', ['id' => $content->id, 'message' => $e->getMessage(), 'exception' => $e]);
                $priced[] = [$content, null];
            }
        }

        return $priced;
    }
}
