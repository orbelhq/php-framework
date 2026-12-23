<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Tests\Contracts\IdempotencyContract;
use Override;

final class IdempotencyServerTest extends IdempotencyContract
{
    #[Override]
    protected static function url(): string
    {
        return (string) getenv('DATABASE_URL');
    }
}
