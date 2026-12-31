<?php

declare(strict_types=1);

namespace App\Badges\Infrastructure;

use App\Badges\Domain\Badge;
use App\Badges\Domain\BadgeRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlBadgeRepository implements BadgeRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Badge $badge): void
    {
        $this->database->save('badges', $badge);
    }
}
