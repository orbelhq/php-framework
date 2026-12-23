<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;

/**
 * Adds fake rows, for `orbel db seed`. A file of `database/seeds` returns a function that receives it, with the
 * services that create the rows:
 *
 * ```php
 * return static function (Seeder $seeder, UserService $users): void {
 *     $seeder->add('users', 20, static fn(Fake $fake, int $number): User => $users->create(CreateUserParams::of([
 *         'email' => sprintf('user%d@example.com', $number),
 *         'name' => $fake->name(),
 *     ])));
 * };
 * ```
 */
final class Seeder
{
    /** @var array<string, int> how many rows were added under each name */
    public private(set) array $counts = [];

    private readonly Fake $fake;

    public function __construct()
    {
        $this->fake = new Fake();
    }

    /**
     * Creates some rows under a name, one after the other. It stops at the first one refused.
     *
     * @param Closure(Fake, int): mixed $create receives the fake values and the number of the row, from 1
     */
    public function add(string $name, int $count, Closure $create): void
    {
        for ($number = 1; $number <= $count; ++$number) {
            $create($this->fake, $number);
            $this->counts[$name] = ($this->counts[$name] ?? 0) + 1;
        }
    }
}
