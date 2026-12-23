<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use Orbel\Tests\Contracts\MigratorContract;
use Override;

final class MigratorServerTest extends MigratorContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open((string) getenv('DATABASE_URL'), '');
    }
}
