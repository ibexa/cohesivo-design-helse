<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use BadMethodCallException;
use Closure;

/**
 * A cart, cart entry, summary or price double: `getX()` / `isX()` read property `x`, as the cart bundle's value objects
 * expose their data through getters only. A Closure property is called, so a getter can throw (a product that is gone).
 */
final class CartValue extends \stdClass
{
    /** @param array<string, mixed> $properties */
    public function __construct(array $properties)
    {
        foreach ($properties as $name => $value) {
            $this->{$name} = $value;
        }
    }

    /** @param list<mixed> $arguments */
    public function __call(string $method, array $arguments): mixed
    {
        if (preg_match('/^(get|is)([A-Z]\w*)$/', $method, $match) !== 1) {
            throw new BadMethodCallException($method);
        }
        $value = $this->{lcfirst($match[2])};

        return $value instanceof Closure ? $value() : $value;
    }
}
