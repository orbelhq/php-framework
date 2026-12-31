<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Validation\FieldPath;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;

/** @internal */
final readonly class FromText implements ValueReader
{
    public function __construct(private ValueReader $value) {}

    #[Override]
    public function read(mixed $sent, FieldPath $path): mixed
    {
        return $this->value->read(match (true) {
            is_string($sent) && (string) (int) $sent === $sent => (int) $sent,
            $sent === 'true' => true,
            $sent === 'false' => false,
            default => $sent,
        }, $path);
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        return $this->value->schema($named);
    }
}
