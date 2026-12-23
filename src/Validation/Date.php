<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use Orbel\Codec\Date as CalendarDate;
use Override;

/**
 * A calendar date: `2026-12-31`. A property of type `DateTimeImmutable` takes a date and a time instead.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Date implements Rule
{
    #[Override]
    public function refusal(mixed $value): ?string
    {
        return CalendarDate::parse($value) !== null ? null : 'must be a date such as 2026-12-31';
    }

    #[Override]
    public function schema(string $type): array
    {
        return ['format' => 'date'];
    }
}
