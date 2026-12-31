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
     * @param string $kind what a route names with `->accepts(…)`
     * @param ?string $id of its key, null when it has none
     * @param ?DateTimeImmutable $lastUsedAt null when it never called
     */
    public function __construct(
        public string $kind,
        public ?string $id = null,
        public ?DateTimeImmutable $lastUsedAt = null,
    ) {}
}
