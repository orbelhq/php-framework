<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use Orbel\Persistence\Backup\Definers;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DefinersTest extends TestCase
{
    private string $copy = '';

    #[Override]
    protected function setUp(): void
    {
        $this->copy = sys_get_temp_dir() . '/copy_' . bin2hex(random_bytes(6));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testBringsBackAViewWhoseAccountIsUnknown(string $server): void
    {
        $base = TestDatabase::empty($server)->prepare('CREATE TABLE products (name VARCHAR(20));');
        $base->prepare("INSERT INTO products (name) VALUES ('Ann''s lamp');");
        $account = $base->connection->engine->name() === 'mysql' ? 'DEFINER=`gone`@`%` ' : '';
        $base->prepare("CREATE {$account}VIEW catalog AS SELECT name FROM products WHERE name <> 'Zoë''s';");
        $base->connection->engine->backup()->save($this->copy);
        $new = TestDatabase::empty($server);

        // An empty file is already a database for SQLite.
        if ($server === 'sqlite:') {
            unlink(substr($new->address, strlen($server)));
        }

        $new->connection->engine->backup()->restore($this->copy);

        $new->prepare('CREATE TABLE seen AS SELECT name FROM catalog;');

        $lamp = array_first($new->again()->reads()->rows('SELECT name FROM seen'));
        self::assertSame("Ann's lamp", $lamp?->text('name'));
    }

    #[TestWith(['/*!50013 DEFINER=`ann`@`%` SQL SECURITY DEFINER */'], 'a view')]
    #[TestWith(['CREATE DEFINER=`ann`@`%` FUNCTION `one`() RETURNS int'], 'a function')]
    #[TestWith(['/*!50003 CREATE*/ /*!50017 DEFINER=`ann`@`%`*/ /*!50003 TRIGGER `count`'], 'a trigger')]
    public function testTakesTheAccountAway(string $line): void
    {
        file_put_contents($this->copy, "\n{$line}\nEND");

        Definers::remove($this->copy);

        $spaces = str_repeat(' ', strlen('DEFINER=`ann`@`%`'));
        self::assertSame(
            "\n" . str_replace('DEFINER=`ann`@`%`', $spaces, $line) . "\nEND",
            file_get_contents($this->copy),
        );
    }

    #[TestWith(["INSERT INTO `notes` VALUES ('CREATE DEFINER=`ann`@`%` ');\n"], 'a value')]
    #[TestWith(["/*!50001 VIEW `a` AS select 'DEFINER=`ann`@`%`' */;\n"], 'the text of a view')]
    public function testLeavesTheRest(string $line): void
    {
        file_put_contents($this->copy, $line);

        Definers::remove($this->copy);

        self::assertSame($line, file_get_contents($this->copy));
    }

    public function testLeavesTheMiddleOfAVeryLongLine(): void
    {
        $line = str_repeat('a', 65_535) . 'CREATE DEFINER=`ann`@`%` ';
        file_put_contents($this->copy, $line);

        Definers::remove($this->copy);

        self::assertSame($line, file_get_contents($this->copy));
    }
}
