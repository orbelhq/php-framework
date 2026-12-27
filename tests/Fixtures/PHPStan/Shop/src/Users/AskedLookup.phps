<?php

declare(strict_types=1);

namespace App\Users;

final readonly class AskedLookup
{
    public function __construct(private UserLookup $lookup) {}
}
