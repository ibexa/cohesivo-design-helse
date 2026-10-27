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
use Ibexa\DesignHelse\Twig\ProductExtension;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The products of the saved list (saved_list/index.html.twig, modules/saved-list.js), the Twig counterpart of the
 * headless `/api/list-products` route: `GET ?codes=A,B` answers
 * `{cards: {code: html}, rows: [{code, name, type, price}], missing: [code]}`.
 *
 * - `cards` are the Helse product card of each product, rendered here so the page shows the same card as a listing.
 * - `rows` are what the print list and the CSV export show: the name, the translated product type and the formatted
 *   price (null without one), in the order of the codes.
 * - `missing` holds only the codes that definitely do not exist, which the script then removes from the visitor's
 *   list. A product the visitor may not view, or one that fails to load, is left out of all three, so a passing
 *   problem never deletes a saved product.
 *
 * Codes are capped at {@see self::MAX_CODES}, deduplicated and must match {@see self::CODE_PATTERN}; anything else is
 * ignored. The answer is `private, max-age=0`: prices follow the visitor's price context (currency, customer group),
 * not only the query.
 */
final class SavedListProductsController
{
    public const int MAX_CODES = 100;

    /** Product codes as product-catalog accepts them; anything else is never looked up. */
    public const string CODE_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    private const string CARD = '@ibexadesign/components/product_card.html.twig';

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ProductServiceInterface $productService,
        private readonly ProductExtension $products,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function __invoke(Request $request): JsonResponse
    {
        $cards = [];
        $rows = [];
        $missing = [];
        // all() rather than get(): `?codes[]=x` must not become a 400 from InputBag.
        foreach (self::parseCodes($request->query->all()['codes'] ?? '') as $code) {
            try {
                $summary = $this->products->summary($this->productService->getProduct($code));
                $card = $this->twig->render(self::CARD, ['summary' => $summary]);
            } catch (NotFoundException) {
                $missing[] = $code;
                continue;
            } catch (UnauthorizedException) {
                continue;
            } catch (\Throwable $e) {
                $this->logger->error('Saved list: product {code} could not be loaded: {message}', ['code' => $code, 'message' => $e->getMessage(), 'exception' => $e]);
                continue;
            }
            $cards[$code] = $card;
            $rows[] = ['code' => $code, 'name' => $summary->name, 'type' => $this->typeLabel($summary->typeIdentifier), 'price' => $summary->price];
        }

        $response = new JsonResponse(['cards' => (object)$cards, 'rows' => $rows, 'missing' => $missing]);
        $response->setPrivate();
        $response->setMaxAge(0);

        return $response;
    }

    /**
     * The valid codes of a comma list (`?codes=` here, `?items=` on the page), deduplicated, in order, at most
     * {@see self::MAX_CODES}. A value that is not a string gives none.
     *
     * @return list<string>
     */
    public static function parseCodes(mixed $value): array
    {
        if (!is_string($value)) {
            return [];
        }
        $codes = array_filter(array_map('trim', explode(',', $value)), static fn (string $code): bool => preg_match(self::CODE_PATTERN, $code) === 1);

        return array_slice(array_values(array_unique($codes)), 0, self::MAX_CODES);
    }

    /**
     * The product type as the card's eyebrow shows it: the `producttype.<identifier>` label, else the identifier
     * humanised (`skin_care_product` → "Skin care product").
     */
    private function typeLabel(string $identifier): string
    {
        $key = 'producttype.' . $identifier;
        $label = $this->translator->trans($key, [], 'helse');

        return $label !== $key ? $label : ucfirst(strtolower(str_replace('_', ' ', $identifier)));
    }
}
