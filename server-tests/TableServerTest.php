<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use Orbel\Domain\RefusedException;
use Orbel\Tests\Contracts\Note;
use Orbel\Tests\Contracts\TableContract;
use Override;

final class TableServerTest extends TableContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open((string) getenv('DATABASE_URL'), '');
    }

    public function testAValueTooLargeForItsColumnIsRefused(): void
    {
        $unfit = new RefusedException(
            'A value does not fit its column, such as a number or a text too large for it.',
        );

        self::assertRefused($unfit, fn(): Note => $this->notes->create(['title' => str_repeat('n', 21)]));
        self::assertRefused($unfit, fn(): Note => $this->notes->create(['title' => 'a', 'weight' => 10_000]));
        self::assertRefused($unfit, fn(): Note => $this->notes->create(['title' => 'a', 'level' => 9_999_999_999]));
    }
}
