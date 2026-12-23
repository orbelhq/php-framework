<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use Override;

/**
 * An email address: `ada@example.com`, whose domain has a dot. A name, `Ada <ada@example.com>`, is refused.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Email implements Rule
{
    private const string PATTERN = '/^[a-z0-9!#$%&\'*+\/=?^_`{|}~-]+(\.[a-z0-9!#$%&\'*+\/=?^_`{|}~-]+)*'
        . '@([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]([a-z0-9-]*[a-z0-9])?\z/i';

    #[Override]
    public function refusal(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1 ? null : 'must be a valid email address';
    }

    #[Override]
    public function schema(string $type): array
    {
        return ['format' => 'email'];
    }
}
