<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use Orbel\Tests\Fixtures\ServerShop;
use Orbel\Tests\Fixtures\ShopTestCase;
use Override;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The tests of a project whose migrations are written for the server.
 */
final class ProjectServerTest extends ShopTestCase
{
    private ServerShop $shop;

    #[Override]
    protected function setUp(): void
    {
        $this->shop = new ServerShop(self::running()->driver());
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->shop->remove();
    }

    #[Override]
    protected function folder(): string
    {
        return $this->shop->folder;
    }

    /**
     * The database of the running API.
     */
    private static function running(): Database
    {
        return Database::open((string) getenv('DATABASE_URL'), '');
    }

    #[TestWith(['the first test'])]
    #[TestWith(['the next one, which finds no row of the first'])]
    public function testEachTestStartsWithNewTablesAndTheFirstId(string $test): void
    {
        $this->createDune()->assertJson(['data' => self::STORED]);
        $this->service(Database::class)->run('INSERT INTO copies (book_id) VALUES (1)');
        $this->service(Database::class)->run('CREATE VIEW lent AS SELECT book_id FROM copies');

        $this->get(self::BOOKS)->assertJsonPath('meta.total', 1);
    }

    public function testAWriteIsRefusedThenAcceptedAsInProduction(): void
    {
        $this->createDune();

        $this->post(self::BOOKS, self::BOOK)->assertInvalid('isbn');
        $this->post(self::BOOKS, ['isbn' => 'emma-1815'] + self::BOOK)->assertCreated();
    }

    public function testTheTablesAreThoseOfTheDatabaseOfTheTests(): void
    {
        $this->createDune();
        $running = self::running();
        $sql = "SELECT table_name FROM information_schema.tables WHERE table_name = 'books' AND table_schema IN (%s)";
        $schema = $running->driver() === 'mysql' ? 'DATABASE()' : 'current_schema()';

        self::assertSame([], $running->select(sprintf($sql, $schema)));
    }
}
