<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;

/**
 * How a parameter of a handler gets its value from a request.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Argument
{
    /**
     * @param Closure(Call): mixed $read
     */
    public function __construct(public string $name, public Closure $read) {}
}
