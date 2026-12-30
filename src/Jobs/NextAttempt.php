<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use DateTimeImmutable;

/**
 * What a job that did not succeed becomes.
 *
 * @internal
 */
final readonly class NextAttempt
{
    /** @param ?int $milliseconds null when only a person can ask for another attempt */
    private function __construct(private ?int $milliseconds, public bool $countsAFailure) {}

    public static function afterAFailure(int $milliseconds): self
    {
        return new self($milliseconds, true);
    }

    /** The job itself did not fail: something that it needs is not there for now. */
    public static function postponed(int $milliseconds): self
    {
        return new self($milliseconds, false);
    }

    public static function setAside(): self
    {
        return new self(null, true);
    }

    public function isSetAside(): bool
    {
        return $this->milliseconds === null;
    }

    public function after(DateTimeImmutable $now): ?DateTimeImmutable
    {
        return $this->milliseconds === null ? null : $now->modify("+{$this->milliseconds} milliseconds");
    }
}
