<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use Orbel\Tests\Contracts\SessionsContract;
use Override;

final class SessionsServerTest extends SessionsContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open((string) getenv('DATABASE_URL'), '');
    }
}
