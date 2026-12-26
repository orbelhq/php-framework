<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Prunable;
use Generator;

final readonly class UserQueue implements Prunable
{
    public function pruning(): Generator
    {
        yield 1;
    }
}
