<?php

declare(strict_types=1);

namespace Orbel\Domain;

use RuntimeException;

/**
 * Another row already has the value of a unique field. The API answers `422` with the field, as for a wrong input.
 */
final class TakenException extends RuntimeException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct(sprintf('The %s field is already taken.', $field));
    }
}
