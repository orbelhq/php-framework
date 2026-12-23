<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use DateTimeImmutable;
use Orbel\Codec\Date;
use Orbel\Validation\Place;
use Override;

/**
 * A date and time of RFC 3339 with its offset: `2026-12-31T20:00:00Z`, `2026-12-31T20:00:00.5+01:00`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class DateTimeType implements ValueType
{
    private const string PATTERN = '/^(\d{4}-\d{2}-\d{2})T([01]\d|2[0-3])(:[0-5]\d){2}(\.\d+)?'
        . '(Z|[+-]([01]\d|2[0-3]):[0-5]\d)\z/i';

    #[Override]
    public function read(mixed $value, Place $place): ?DateTimeImmutable
    {
        return is_string($value) && preg_match(self::PATTERN, $value, $match) === 1 && Date::parse($match[1]) !== null
            ? new DateTimeImmutable($value)
            : $place->refuse('must be a date and time such as 2026-12-31T20:00:00Z');
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => 'string', 'format' => 'date-time'];
    }
}
