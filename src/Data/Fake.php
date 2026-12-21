<?php

declare(strict_types=1);

namespace Orbel\Data;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Simple fake values for seeds. The same seed gives the same values, so a demo looks the same every time.
 */
final readonly class Fake
{
    private const array FIRST_NAMES = [
        'Ada', 'Alan', 'Amina', 'Grace', 'Hassan', 'Ines', 'Kofi', 'Linus', 'Mei', 'Noor', 'Omar', 'Sofia',
    ];

    private const array LAST_NAMES = [
        'Diallo', 'Hopper', 'Kim', 'Lovelace', 'Martin', 'Mensah', 'Nguyen', 'Silva', 'Tanaka', 'Turing',
    ];

    private const array WORDS = [
        'alpha', 'blue', 'cloud', 'delta', 'east', 'field', 'green', 'harbor', 'island', 'light',
        'north', 'ocean', 'paper', 'river', 'stone', 'tower', 'valley', 'wind',
    ];

    /** 2026-01-01 00:00 UTC, the first day that `date()` gives. */
    private const int FIRST_DAY = 1767225600;

    private const int SECONDS_A_DAY = 86400;

    private Randomizer $random;

    public function __construct(int $seed = 1)
    {
        $this->random = new Randomizer(new Mt19937($seed));
    }

    public function name(): string
    {
        return $this->pick(self::FIRST_NAMES) . ' ' . $this->pick(self::LAST_NAMES);
    }

    public function email(): string
    {
        return sprintf('%s.%d@example.com', strtolower($this->pick(self::FIRST_NAMES)), $this->number(1, 9999));
    }

    public function word(): string
    {
        return $this->pick(self::WORDS);
    }

    public function sentence(int $words = 6): string
    {
        $list = array_map(fn(): string => $this->word(), range(1, max(1, $words)));

        return ucfirst(implode(' ', $list)) . '.';
    }

    public function number(int $min = 1, int $max = 100): int
    {
        return $this->random->getInt($min, $max);
    }

    public function boolean(): bool
    {
        return $this->random->getInt(0, 1) === 1;
    }

    /**
     * A date of 2026, as `YYYY-MM-DD`.
     */
    public function date(): string
    {
        return gmdate('Y-m-d', self::FIRST_DAY + self::SECONDS_A_DAY * $this->number(0, 364));
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $values
     *
     * @return T
     */
    public function pick(array $values): mixed
    {
        return $values[$this->random->getInt(0, count($values) - 1)];
    }
}
