<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Override;

/** @internal */
final readonly class FromText implements ValueReader
{
    public function __construct(private ValueReader $value) {}

    #[Override]
    public function read(mixed $sent, FieldPath $path): mixed
    {
        $isNumber = is_string($sent) && preg_match('/\A(?:0|-?[1-9]\d{0,17})\z/', $sent) === 1;

        return $this->value->read(match (true) {
            $isNumber => (int) $sent,
            $sent === 'true' => true,
            $sent === 'false' => false,
            default => $sent,
        }, $path);
    }
}
