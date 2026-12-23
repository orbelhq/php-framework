<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use Override;

/**
 * The smallest size of a field: the characters of a text, the value of a number, the elements of a list or the
 * kilobytes of a file.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Min implements Rule
{
    public function __construct(private int|float $limit) {}

    #[Override]
    public function refusal(mixed $value): ?string
    {
        $size = Size::of($value);

        return $size->amount >= $this->limit ? null : rtrim("must be at least {$this->limit} {$size->unit}");
    }

    #[Override]
    public function schema(string $type): array
    {
        return Size::keyword('min', $type, $this->limit);
    }
}
