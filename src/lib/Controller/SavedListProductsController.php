<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Controller;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\ProductCatalog\ProductServiceInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductInterface;
use Ibexa\DesignHelse\Twig\ProductExtension;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Twig\Environment;

/**
 * The products of the saved list (saved_list/index.html.twig, modules/saved-list.js), the Twig counterpart of the
 * headless `/api/list-products` route: `GET ?codes=A,B` answers
 * `{cards: {code: html}, rows: [{code, name, type, price}], missing: [code]}`.
 *
 * - `cards` are the Helse product card of each product, rendered here so the page shows the same card as a listing.
 * - `rows` are what the print list and the CSV export show: the name, the translated product type and the formatted
 *   price (null without one), in the order of the codes.
 * - With the cart bundle, each card gets "Add to cart" (`add_to_cart`, disabled when the cart refuses the product: a
 *   base product with variants, one out of stock or without a price). The bundle is asked through its Twig function
 *   `ibexa_get_products_that_can_be_added_to_cart`, once for every product of the request; without the bundle, or when
 *   the check fails, the cards have no button. The answer depends on the visitor's cart, which the private answer
 *   allows.
 * - `missing` holds only the codes that definitely do not exist, which the script then removes from the visitor's
 *   list. A product the visitor may not view, or one that fails to load, is left out of all three, so a passing
 *   problem never deletes a saved product.
 *
 * Codes are capped at {@see self::CODES_PER_REQUEST} (the script asks in batches of that size), deduplicated and must
 * match {@see self::CODE_PATTERN}; anything else is ignored. The answer is `private, max-age=0`: prices follow the
 * visitor's price context (currency, customer group), not only the query.
 *
 * Each code is a product load, a price and stock lookup and a card render, for anyone, signed in or not, so requests
 * are rate limited by client IP (`framework.rate_limiter.helse_saved_list`, prepended by the bundle; a project
 * overrides its limit there). Over the limit the answer is a 429, which the script treats as any failed request: the
 * codes stay saved and load next time.
 */
final class SavedListProductsController
{
    /** The most codes a list or a shared link holds ({@see self::parseCodes()}). */
    public const int MAX_CODES = 100;

    /** The most codes one request looks up; modules/saved-list.js asks in batches of this size. */
    public const int CODES_PER_REQUEST = 48;

    /** Product codes as product-catalog accepts them; anything else is never looked up. */
    public const string CODE_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    private const string CARD = '@ibexadesign/components/product_card.html.twig';

    /** The cart bundle's batch check, `code => bool`; a Twig function so this class compiles without the bundle. */
    private const string CAN_ADD_TO_CART = 'ibexa_get_products_that_can_be_added_to_cart';

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ProductServiceInterface $productService,
        private readonly ProductExtension $products,
        private readonly Environment $twig,
        ?LoggerInterface $logger = null,
        private readonly ?RateLimiterFactoryInterface $limiter = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function __invoke(Request $request): JsonResponse
    {
        $limit = $this->limiter?->create($request->getClientIp() ?? 'unknown')->consume();
        if ($limit !== null && !$limit->isAccepted()) {
            $response = new JsonResponse(['error' => 'Too many requests'], Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string)max(1, $limit->getRetryAfter()->getTimestamp() - time()));
            $response->setPrivate();
            $response->setMaxAge(0);

            return $response;
        }

        $found = [];
        $missing = [];
        // all() rather than get(): `?codes[]=x` must not become a 400 from InputBag.
        foreach (self::parseCodes($request->query->all()['codes'] ?? '', self::CODES_PER_REQUEST) as $code) {
            try {
                $found[$code] = $this->productService->getProduct($code);
            } catch (NotFoundException) {
                $missing[] = $code;
            } catch (UnauthorizedException) {
            } catch (\Throwable $e) {
                $this->logFailure($code, $e);
            }
        }

        $addable = $this->addableToCart($found);
        $cards = [];
        $rows = [];
        foreach ($found as $code => $product) {
            try {
                $summary = $this->products->summary($product);
                $card = $this->twig->render(self::CARD, ['summary' => $summary, 'add_to_cart' => $addable === null ? null : ($addable[$code] ?? false)]);
            } catch (NotFoundException) {
                $missing[] = $code;
                continue;
            } catch (UnauthorizedException) {
                continue;
            } catch (\Throwable $e) {
                $this->logFailure($code, $e);
                continue;
            }
            $cards[$code] = $card;
            $rows[] = ['code' => $code, 'name' => $summary->name, 'type' => $this->products->typeLabel($summary), 'price' => $summary->price];
        }

        $response = new JsonResponse(['cards' => (object)$cards, 'rows' => $rows, 'missing' => $missing]);
        $response->setPrivate();
        $response->setMaxAge(0);

        return $response;
    }

    /**
     * Whether each product can go to the cart, by code; null without the cart bundle or when its check fails (the cards
     * then have no button).
     *
     * @param array<string, ProductInterface> $products
     *
     * @return array<string, bool>|null
     */
    private function addableToCart(array $products): ?array
    {
        $check = $this->twig->getFunction(self::CAN_ADD_TO_CART)?->getCallable();
        if ($check === null || $products === []) {
            return null;
        }

        try {
            $result = $check(array_values($products));
        } catch (\Throwable $e) {
            $this->logger->error('Saved list: the cart check failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return null;
        }

        return is_array($result) ? array_map(static fn (mixed $can): bool => $can === true, $result) : null;
    }

    private function logFailure(string $code, \Throwable $e): void
    {
        $this->logger->error('Saved list: product {code} could not be loaded: {message}', ['code' => $code, 'message' => $e->getMessage(), 'exception' => $e]);
    }

    /**
     * The valid codes of a comma list (`?codes=` here, `?items=` on the page), deduplicated, in order, at most $max.
     * A value that is not a string gives none.
     *
     * @return list<string>
     */
    public static function parseCodes(mixed $value, int $max = self::MAX_CODES): array
    {
        if (!is_string($value)) {
            return [];
        }
        $codes = array_filter(array_map('trim', explode(',', $value)), static fn (string $code): bool => preg_match(self::CODE_PATTERN, $code) === 1);

        return array_slice(array_values(array_unique($codes)), 0, $max);
    }
}
