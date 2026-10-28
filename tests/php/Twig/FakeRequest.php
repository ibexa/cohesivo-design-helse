<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

/**
 * A request stand-in for tests that describe `app.request` as a plain object (`(object)['locale' => 'de_DE']`): it keeps
 * those properties and adds the one method the controller-page frames call, `hasPreviousSession()`, answering false (no
 * session, so no flashes are read).
 */
#[\AllowDynamicProperties]
final class FakeRequest
{
    public static function from(\stdClass $properties): self
    {
        $request = new self();
        foreach (get_object_vars($properties) as $name => $value) {
            $request->{$name} = $value;
        }

        return $request;
    }

    public function hasPreviousSession(): bool
    {
        return false;
    }

    /** The storefront's meta tags read `app.request.get('siteaccess').name`. */
    public function get(string $key): ?object
    {
        return 'siteaccess' === $key ? (object)['name' => 'site'] : null;
    }
}
