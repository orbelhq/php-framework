<?php

declare(strict_types=1);

namespace App\Badges\Domain;

use Orbel\Domain\AggregateRoot;

final class Badge extends AggregateRoot
{
    private function __construct(
        public readonly BadgeId $id,
        public readonly UserId $userId,
        public readonly string $codeHash,
    ) {}

    public static function give(BadgeId $id, UserId $userId, string $codeHash): self
    {
        return new self($id, $userId, $codeHash);
    }
}
