<?php

declare(strict_types=1);

namespace Orbel\Domain;

use LogicException;

/** @internal */
final class UnknownClass extends LogicException
{
    public static function named(string $class): self
    {
        return new self(
            "{$class} is not the type of a field, a parameter or a result in the folder Domain, Application "
            . 'or Infrastructure of a domain, so the core did not read it at the start. Write it there (I5).',
        );
    }
}
