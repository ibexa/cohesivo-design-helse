<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Controller;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\HttpCache\Handler\ContentTagInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cache headers of the package's own pages (the tag page, the saved list frame), as content views get them:
 * `public` with `s-maxage` of `content.default_ttl` when the siteaccess has `content.view_cache` and
 * `content.ttl_cache` on, else Symfony's `private` default. The shared cache varies them on the user context hash, as
 * any content view.
 *
 * Locations a page lists are tagged (`l<id>`) when ibexa/http-cache is installed, so editing or hiding one of them
 * purges the page; anything else (a page newly tagged, say) shows once the TTL runs out.
 */
final class PageCache
{
    public function __construct(
        private readonly ConfigResolverInterface $configResolver,
        private readonly ?ContentTagInterface $tagger = null,
    ) {
    }

    /**
     * @param list<int> $locationIds
     */
    public function configure(Response $response, array $locationIds = []): Response
    {
        if (!$this->configResolver->getParameter('content.view_cache')) {
            return $response;
        }
        $response->setPublic();
        if ($this->configResolver->getParameter('content.ttl_cache')) {
            $response->setSharedMaxAge((int)$this->configResolver->getParameter('content.default_ttl'));
        }
        if ($locationIds !== [] && $this->tagger !== null) {
            $this->tagger->addLocationTags($locationIds);
        }

        return $response;
    }
}
