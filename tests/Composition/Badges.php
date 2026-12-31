<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use Orbel\Security\AccountPart;
use Override;

final class Badges implements AccountPart
{
    /** @var list<string> */
    public private(set) array $revoked = [];

    #[Override]
    public function revokeAll(string $userId): void
    {
        $this->revoked[] = $userId;
    }
}
