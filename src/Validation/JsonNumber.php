<?php

declare(strict_types=1);

namespace Orbel\Validation;

/**
 * A number that is not an int, as the sender wrote it: a float would lose some of its digits.
 *
 * @internal
 */
final readonly class JsonNumber
{
    public function __construct(public string $digits) {}
}
