<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Validation\FieldPath;
use Orbel\Validation\JsonNumber;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;

/**
 * Reads the digits of a number that a service writes as a number or as a text (B43).
 *
 * @internal
 */
final readonly class DigitsReader implements ValueReader
{
    #[Override]
    public function read(mixed $sent, FieldPath $path): ?string
    {
        return match (true) {
            $sent instanceof JsonNumber => $sent->digits,
            is_int($sent) => (string) $sent,
            default => new TextReader()->read($sent, $path),
        };
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        return new Schema(['type' => ['number', 'string']]);
    }
}
