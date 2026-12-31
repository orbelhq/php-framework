<?php

declare(strict_types=1);

namespace App\Badges\Application;

use Orbel\Application\Caller;
use Orbel\Domain\ListOf;

interface BadgeQueries
{
    /** @return list<BadgeOwner> */
    #[ListOf(BadgeOwner::class)]
    public function listOwners(Caller $caller, string $codeHash): array;
}
