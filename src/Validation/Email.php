<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use Override;

/**
 * An email address: `ada@example.com`.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Email implements Rule
{
    #[Override]
    public function refusal(mixed $value): ?string
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? null : 'must be a valid email address';
    }

    #[Override]
    public function schema(string $type): array
    {
        return ['format' => 'email'];
    }
}
