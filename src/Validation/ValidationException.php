<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Http\HttpException;

/**
 * Rendered as a 422 problem document with an `errors` member: field => list of messages.
 */
final class ValidationException extends HttpException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(422, 'The request body is invalid.', ['errors' => $errors]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
