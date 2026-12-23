<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use Override;

/**
 * An `http` or `https` URL. A server that then calls it must still refuse the addresses of its own network.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Url implements Rule
{
    #[Override]
    public function refusal(mixed $value): ?string
    {
        return is_string($value) && self::isUrl($value) ? null : 'must be a valid http or https URL';
    }

    #[Override]
    public function schema(string $type): array
    {
        return ['format' => 'uri'];
    }

    private static function isUrl(string $value): bool
    {
        return preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }
}
