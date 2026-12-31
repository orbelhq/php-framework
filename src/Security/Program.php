<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;

/**
 * What calls in the name of a user, without a session.
 *
 * @internal
 */
final readonly class Program
{
    /**
     * @param class-string $kind what a route names with `->accepts(…)`
     * @param ?DateTimeImmutable $lastUsedAt null when it never called
     */
    public function __construct(
        public string $kind,
        public string $id,
        public ?DateTimeImmutable $lastUsedAt = null,
    ) {}
}
