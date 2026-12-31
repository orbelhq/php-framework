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

    /** @param ?DateTimeImmutable $signedInAt null when nobody is signed in */
    public function __construct(public Caller $caller, private ?DateTimeImmutable $signedInAt = null) {}

    public function isRecent(): bool
    {
        return $this->signedInAt > $this->caller->now->modify(self::RECENT);
    }
}
