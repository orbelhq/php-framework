<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use DateTimeImmutable;
use DateTimeZone;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;

/**
 * RFC 3339. The distance from UTC is required, so that nobody guesses it.
 *
 * @internal
 */
final readonly class DateTimeReader implements ValueReader
{
    private const string DAY = '(\d{4})-(\d\d)-(\d\d)';

    private const string TO_THE_MINUTE = '(?:[01]\d|2[0-3]):[0-5]\d';

    private const string SECONDS = ':[0-5]\d(?:\.\d+)?';

    private const string DISTANCE = '(?:Z|[+-]' . self::TO_THE_MINUTE . ')';

    private const string FORM = '/\A' . self::DAY . 'T' . self::TO_THE_MINUTE . self::SECONDS . self::DISTANCE . '\z/';

    #[Override]
    public function read(mixed $sent, FieldPath $path): ?DateTimeImmutable
    {
        if (!is_string($sent)) {
            $path->refuse('wrong_type', 'must be a text');

            return null;
        }

        $time = self::time($sent);

        if ($time === null) {
            $path->refuse('invalid_date', 'must be a time such as 2027-01-05T09:00:00Z');
        }

        return $time;
    }

    private static function time(string $sent): ?DateTimeImmutable
    {
        if (preg_match(self::FORM, $sent, $part) !== 1 || !checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        // PHP keeps 6 decimals, and rounds a long fraction up to the next second.
        $kept = (string) preg_replace('/(\.\d{6})\d+/', '$1', $sent);
        $time = new DateTimeImmutable($kept)->setTimezone(new DateTimeZone('UTC'));

        // Its year in UTC can be 0 or 10000, that RFC 3339 cannot write.
        return preg_match('/\A(?!0000)\d{4}\z/', $time->format('Y')) === 1 ? $time : null;
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        return new Schema(['type' => 'string', 'format' => 'date-time']);
    }
}
