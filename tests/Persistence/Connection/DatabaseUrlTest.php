<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Connection;

use InvalidArgumentException;
use Orbel\Persistence\Connection\DatabaseUrl;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DatabaseUrlTest extends TestCase
{
    #[TestDox('Chooses $engine for $address')]
    #[TestWith(['sqlite:data/app.db', 'sqlite'])]
    #[TestWith(['mysql://ann:p%40ss@db/shop', 'mysql'])]
    #[TestWith(['postgresql://ann@[::1]:5433/shop', 'postgresql'])]
    public function testChoosesTheDatabase(string $address, string $engine): void
    {
        self::assertSame($engine, DatabaseUrl::engine('DATABASE_URL', $address, [])->name());
    }

    #[TestWith(['oracle://ann:secret@db/shop'], 'another database')]
    #[TestWith(['mysql://ann:secret@db'], 'no name')]
    #[TestWith(['postgresql://db/shop?password=secret'], 'no account')]
    #[TestWith(['secret'], 'not an address')]
    public function testNamesTheSettingAndNeverThePassword(string $address): void
    {
        try {
            DatabaseUrl::engine('DATABASE_REPLICA_URL', $address, []);
            self::fail('This address is accepted.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringContainsString('DATABASE_REPLICA_URL', $refusal->getMessage());
            self::assertStringNotContainsString('secret', $refusal->getMessage());
        }
    }
}
