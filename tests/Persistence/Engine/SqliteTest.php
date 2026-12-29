<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use InvalidArgumentException;
use Orbel\Persistence\Engine\Sqlite;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SqliteTest extends TestCase
{
    public function testNeverCreatesTheFileOfAWrongAddress(): void
    {
        $file = sys_get_temp_dir() . '/wrong_' . bin2hex(random_bytes(6)) . '.db';

        try {
            new Sqlite($file)->open();
            self::fail('This file does not exist.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringContainsString("The file \"{$file}\" does not exist.", $refusal->getMessage());
            self::assertFileDoesNotExist($file);
        }
    }

    #[TestWith(['foreign_keys', 1], 'a line never points to nothing')]
    #[TestWith(['synchronous', 2], 'what is stored survives a power cut')]
    public function testOpensWithTheSettingsThatKeepTheData(string $setting, int $value): void
    {
        $connection = TestDatabase::empty('sqlite:')->connection;

        $rows = $connection->read(Statement::of("SELECT {$setting} AS value FROM pragma_{$setting}", []));

        self::assertSame([$value], array_map(static fn(Row $row): int => $row->integer('value'), $rows));
    }
}
