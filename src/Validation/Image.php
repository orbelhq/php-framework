<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use Orbel\Filesystem\MimeType;
use Override;
use Psr\Http\Message\UploadedFileInterface;

/**
 * An uploaded JPEG, PNG, GIF or WebP image, read from its content, never from what the client says it is.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Image implements Rule
{
    private const array TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    #[Override]
    public function refusal(mixed $value): ?string
    {
        return $value instanceof UploadedFileInterface && in_array(MimeType::of($value), self::TYPES, true)
            ? null
            : 'must be a JPEG, PNG, GIF or WebP image';
    }

    #[Override]
    public function schema(string $type): array
    {
        return [];
    }
}
