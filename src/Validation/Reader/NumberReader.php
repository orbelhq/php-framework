<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Validation\Between;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;

/** @internal */
final readonly class NumberReader implements ValueReader
{
    public function __construct(private Between $range = new Between(PHP_INT_MIN, PHP_INT_MAX)) {}

    #[Override]
    public function read(mixed $sent, FieldPath $path): ?int
    {
        if (!is_int($sent)) {
            $path->refuse('wrong_type', 'must be a whole number');

            return null;
        }

        if ($sent >= $this->range->min && $sent <= $this->range->max) {
            return $sent;
        }

        $limits = ['min' => $this->range->min, 'max' => $this->range->max];
        $path->refuse('out_of_range', "must be between {$this->range->min} and {$this->range->max}", $limits);

        return null;
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        $isLimited = $this->range->min !== PHP_INT_MIN || $this->range->max !== PHP_INT_MAX;

        return new Schema($isLimited
            ? ['type' => 'integer', 'minimum' => $this->range->min, 'maximum' => $this->range->max]
            : ['type' => 'integer', 'format' => 'int64']);
    }
}
