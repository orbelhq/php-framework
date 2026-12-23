<?php

declare(strict_types=1);

namespace Orbel\Validation;

use RuntimeException;

/**
 * The input breaks rules. The API answers `422` with an `errors` member: field => list of messages.
 */
final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The request is invalid.');
    }
}
