<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Validation\FieldPath;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;

/** @internal */
final readonly class BooleanReader implements ValueReader
{
    #[Override]
    public function read(mixed $sent, FieldPath $path): ?bool
    {
        if (is_bool($sent)) {
            return $sent;
        }

        $path->refuse('wrong_type', 'must be true or false');

        return null;
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        return new Schema(['type' => 'boolean']);
    }
}
