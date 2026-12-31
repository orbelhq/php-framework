<?php

declare(strict_types=1);

namespace Office\Staff\Infrastructure;

use Orbel\Cache\Cache;
use Orbel\Security\AccountPart;
use Override;

final readonly class Badges implements AccountPart
{
    public function __construct(private Cache $cache) {}

    #[Override]
    public function revokeAll(string $userId): void
    {
        $this->cache->forget("badges of {$userId}");
    }
}
