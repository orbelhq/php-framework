<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Validation\ValidationException;
use Orbel\Validation\Validator;

/**
 * The errors a validator reports for an input, or none when it passes.
 */
final class ValidationErrors
{
    /**
     * @param array<mixed> $input
     * @param array<string, string> $rules
     *
     * @return array<string, list<string>>
     */
    public static function of(Validator $validator, array $input, array $rules, ?int $id = null): array
    {
        try {
            $validator->validate($input, $rules, $id);

            return [];
        } catch (ValidationException $error) {
            return $error->errors;
        }
    }
}
