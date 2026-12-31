<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;
use Orbel\Application\Caller;

/**
 * Who calls, and how the core knows it.
 *
 * @internal
 */
final readonly class Authentication
{
    private const string RECENT = '-10 minutes';

    /**
     * @param ?DateTimeImmutable $signedInAt null when nobody is signed in
     * @param ?Program $program null when the user calls without one
     */
    public function __construct(
        public Caller $caller,
        private ?DateTimeImmutable $signedInAt = null,
        public ?Program $program = null,
    ) {}

    /** @param list<class-string> $programs the kinds that a route accepts */
    public function isAccepted(array $programs): bool
    {
        return $this->program === null || in_array($this->program->kind, $programs, true);
    }

    /** @return string whose requests are counted together: each key has its own limit (J11) */
    public function partition(): string
    {
        return $this->program === null ? PartitionKey::caller($this->caller) : "program:{$this->program->id}";
    }

    public function isRecent(): bool
    {
        return $this->signedInAt > $this->caller->now->modify(self::RECENT);
    }
}
