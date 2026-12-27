<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Idempotency;

use Orbel\Filesystem\Files;
use Orbel\Tests\Contracts\IdempotencyContract;
use Override;

final class IdempotencyTest extends IdempotencyContract
{
    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();

        foreach (['', '-wal', '-shm', '-turn', '-bell'] as $end) {
            Files::remove(self::file() . $end);
        }
    }

    #[Override]
    protected static function url(): string
    {
        return 'sqlite:' . self::file();
    }

    private static function file(): string
    {
        return sprintf('%s/orbel-idempotency-%d.sqlite', sys_get_temp_dir(), getmypid());
    }
}
