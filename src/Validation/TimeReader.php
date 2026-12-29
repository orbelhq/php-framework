<?php

declare(strict_types=1);

namespace Orbel\Validation;

use DateTimeImmutable;
use DateTimeZone;
use Override;

/**
 * RFC 3339. The distance from UTC is required, so that nobody guesses it.
 *
 * @internal
 */
final readonly class TimeReader implements ValueReader
{
    private const string DAY = '(\d{4})-(\d\d)-(\d\d)';

    private const string TO_THE_MINUTE = '(?:[01]\d|2[0-3]):[0-5]\d';

    private const string SECONDS = ':[0-5]\d(?:\.\d{1,6})?';

    private const string DISTANCE = '(?:Z|[+-]' . self::TO_THE_MINUTE . ')';

    private const string FORM = '/\A' . self::DAY . 'T' . self::TO_THE_MINUTE . self::SECONDS . self::DISTANCE . '\z/';

    #[Override]
    public function read(mixed $sent, FieldPath $path): ?DateTimeImmutable
    {
        if (!is_string($sent)) {
            $path->refuse('wrong_type', 'must be a text');

            return null;
        }

        if (preg_match(self::FORM, $sent, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return new DateTimeImmutable($sent)->setTimezone(new DateTimeZone('UTC'));
        }

        $path->refuse('invalid_date', 'must be a time such as 2027-01-05T09:00:00Z');

        return null;
    }
}
