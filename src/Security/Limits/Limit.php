<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use LogicException;
use Orbel\Clock\Duration;

/**
 * How often one caller, one address or one value can ask.
 *
 * @internal
 */
final readonly class Limit
{
    public const string CALLER = 'caller';

    public const string IP = 'ip';

    private const int SECONDS_IN_A_MINUTE = 60;

    private const int SECONDS_IN_A_YEAR = 31_536_000;

    private const string FORM = '/\A([1-9]\d{0,8}) per ((\d+ )?.+)\z/';

    /** @param list<string> $per what is counted: the caller, its address, or fields that it sends */
    private function __construct(
        public string $name,
        private string $rate,
        public int $requests,
        public int $seconds,
        public array $per,
    ) {}

    /** @param list<string> $per */
    public static function read(string $text, array $per): self
    {
        $isRead = preg_match(self::FORM, $text, $part) === 1;
        $seconds = $isRead ? Duration::inSeconds(isset($part[3]) ? $part[2] : "1 {$part[2]}") : null;

        if ($seconds === null || $per === []) {
            throw new LogicException(
                "\"{$text}\" is not a limit. Write it as '10 per day' or '5 per 15 minutes', "
                . 'and name what it counts with per: (H20).',
            );
        }

        $name = $per === [self::CALLER] ? $text : "{$text} per " . implode(' and ', $per);

        return new self($name, $text, (int) $part[1], $seconds, $per);
    }

    /** `10 per day per caller`: who is counted is always said. */
    public function sentence(): string
    {
        return "{$this->rate} per " . implode(' and ', $this->per);
    }

    /** The one of every route. */
    public static function perMinute(int $requests): self
    {
        return new self('default', "{$requests} per minute", $requests, self::SECONDS_IN_A_MINUTE, [self::CALLER]);
    }

    /** Nothing is refused: the total says whose turn it is (B36). */
    public static function turns(): self
    {
        return new self('turn', '', PHP_INT_MAX, self::SECONDS_IN_A_YEAR, []);
    }

    /** What one server accepts, when each one only sees its own callers. */
    public function withRequests(int $requests): self
    {
        return new self($this->name, $this->rate, $requests, $this->seconds, $this->per);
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
