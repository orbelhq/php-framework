<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Security\SignIn\SecondStep;
use Override;

/** The phones that give the second proofs. */
final readonly class Phones implements SecondStep
{
    /** @param array<string, list<string>> $codes by user */
    public function __construct(public array $codes) {}

    #[Override]
    public function isReady(string $userId): bool
    {
        return isset($this->codes[$userId]);
    }

    #[Override]
    public function accepts(string $userId, string $code): bool
    {
        return in_array($code, $this->codes[$userId] ?? [], true);
    }
}
