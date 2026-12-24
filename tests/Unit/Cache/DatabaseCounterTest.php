<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use Orbel\Database\Database;
use Orbel\Tests\Contracts\CounterContract;
use Override;

final class DatabaseCounterTest extends CounterContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open('sqlite::memory:', '');
    }
}
