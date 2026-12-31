<?php

declare(strict_types=1);

namespace Orbel\Application;

use DateTimeImmutable;

/** Use `$now` rather than a clock: all that the action stores then has the same moment. */
final readonly class Caller
{
    /** @internal No user has this one. */
    public const string SYSTEM = 'system';

    /**
     * @internal
     * @param string $id empty when nobody is signed in, on a public route
     * @param string $address the IP address of the machine that calls
     */
    public function __construct(
        public DateTimeImmutable $now,
        public string $id = '',
        public string $address = '',
    ) {}

    /**
     * For an action that no user asked.
     *
     * @internal
     */
    public static function system(DateTimeImmutable $now, string $address = ''): self
    {
        return new self($now, self::SYSTEM, $address);
    }
}
