<?php

declare(strict_types=1);

namespace Orbel\Security;

use LogicException;

/**
 * How often one caller, one address or one value can ask.
 *
 * @internal
 */
final readonly class Limit
{
    public const string CALLER = 'caller';

    public const string IP = 'ip';

    private const string FORM = '/\A([1-9]\d{0,8}) per (?:([1-9]\d{0,3}) )?(second|minute|hour|day)s?\z/';

    private const array SECONDS = ['second' => 1, 'minute' => 60, 'hour' => 3_600, 'day' => 86_400];

    /** @param non-empty-list<string> $per what is counted: the caller, its address, or fields that it sends */
    private function __construct(
        public string $name,
        public int $requests,
        public int $seconds,
        public array $per,
    ) {}

    /** @param list<string> $per */
    public static function read(string $text, array $per): self
    {
        if (preg_match(self::FORM, $text, $part) !== 1 || $per === []) {
            throw new LogicException(
                "\"{$text}\" is not a limit. Write it as '10 per day' or '5 per 15 minutes', "
                . 'and name what it counts with per: (H20).',
            );
        }

        $name = $per === [self::CALLER] ? $text : "{$text} per " . implode(' and ', $per);
        $seconds = max(1, (int) $part[2]) * self::SECONDS[$part[3]];

        return new self($name, (int) $part[1], $seconds, $per);
    }

    /** The one of every route. */
    public static function perMinute(int $requests): self
    {
        return new self('default', $requests, self::SECONDS['minute'], [self::CALLER]);
    }

    /** A limit that only names fields is shared by all the callers. */
    public function isOfOneCaller(): bool
    {
        return array_intersect($this->per, [self::CALLER, self::IP]) !== [];
    }

    /** @return list<string> */
    public function fieldNames(): array
    {
        return array_values(array_diff($this->per, [self::CALLER, self::IP]));
    }
}
