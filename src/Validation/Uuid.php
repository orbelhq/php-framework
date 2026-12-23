<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use Override;

/**
 * A UUID: `6f1c2a34-5b6c-4d7e-8f90-a1b2c3d4e5f6`.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Uuid implements Rule
{
    private const string PATTERN = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i';

    #[Override]
    public function refusal(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1 ? null : 'must be a UUID';
    }

    #[Override]
    public function schema(string $type): array
    {
        return ['format' => 'uuid'];
    }
}
