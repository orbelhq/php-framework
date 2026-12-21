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
    public function __construct(public readonly array $errors)
    {
        parent::__construct(422, 'The request is invalid.');
        $this->extensions(['errors' => $errors]);
    }
}
