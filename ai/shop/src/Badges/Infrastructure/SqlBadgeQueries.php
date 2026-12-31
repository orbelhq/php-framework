<?php

declare(strict_types=1);

namespace App\Badges\Infrastructure;

use App\Badges\Application\BadgeOwner;
use App\Badges\Application\BadgeQueries;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlBadgeQueries implements BadgeQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function listOwners(Caller $caller, string $codeHash): array
    {
        return $this->reads->list(BadgeOwner::class, 'FROM badges WHERE code_hash = ?', $codeHash);
    }
}
