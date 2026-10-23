<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Controller;

use Ibexa\DesignHelse\Styleguide\TokenCatalogue;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Reference page for sales and partners: every token and component of the design, rendered with the real
 * stylesheet. It is a plain Symfony route (no content, no location), so it sits under the siteaccess URI prefix
 * like any other route, e.g. `/en/_helse/styleguide`, and renders with the active design's pagelayout.
 */
final class StyleguideController
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('@ibexadesign/styleguide/index.html.twig', [
            'scales' => TokenCatalogue::scales(),
            'semantic' => TokenCatalogue::semantic(),
            'state' => TokenCatalogue::state(),
            'fonts' => TokenCatalogue::fonts(),
            'type_scale' => TokenCatalogue::typeScale(),
            'radii' => TokenCatalogue::radii(),
            'shadows' => TokenCatalogue::shadows(),
            'space' => TokenCatalogue::space(),
            'icons' => TokenCatalogue::icons(),
        ]));
    }
}
