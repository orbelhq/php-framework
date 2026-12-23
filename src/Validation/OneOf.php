<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use Override;

/**
 * One of these values: `#[OneOf('id', '-id', 'name', '-name')]`. A property whose type is a backed enum needs none.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class OneOf implements Rule
{
    /** @var list<int|string> */
    private array $values;

    public function __construct(int|string ...$values)
    {
        $this->values = array_values($values);
    }

    #[Override]
    public function refusal(mixed $value): ?string
    {
        return in_array($value, $this->values, true) ? null : 'must be one of: ' . implode(', ', $this->values);
    }

    #[Override]
    public function schema(string $type): array
    {
        return ['enum' => $this->values];
    }
}
