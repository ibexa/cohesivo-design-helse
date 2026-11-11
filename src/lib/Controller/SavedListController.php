<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * The saved list page (`/<siteaccess>/_helse/list`), the localStorage wish list of installs without the wish list
 * bundle (headless `/list`). The page is a frame: modules/saved-list.js reads the visitor's list from the browser and
 * fills it from {@see SavedListProductsController}, so the HTML carries nothing personal.
 *
 * `?items=A,B` is a list someone shared: the page shows those products read-only, with "Save these to my list".
 *
 * Cached as a content view ({@see PageCache}): the frame is the same for every visitor of a URL.
 */
final class SavedListController
{
    private const string TEMPLATE = '@ibexadesign/saved_list/index.html.twig';

    public function __construct(
        private readonly Environment $twig,
        private readonly ?PageCache $cache = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $items = $request->query->all()['items'] ?? null;
        $shared = is_string($items) && trim($items) !== '';

        $response = new Response($this->twig->render(self::TEMPLATE, [
            'shared' => $shared,
            'shared_codes' => $shared ? SavedListProductsController::parseCodes($items) : [],
        ]));

        return $this->cache?->configure($response) ?? $response;
    }
}
