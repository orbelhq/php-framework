<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use Orbel\Domain\RefusedException;
use Orbel\Foundation\DatabaseFailure;
use Orbel\Tests\Contracts\SqlTestCase;
use Override;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use Throwable;

/**
 * What the errors that a real server gives mean for the client.
 */
final class DatabaseFailureServerTest extends SqlTestCase
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open((string) getenv('DATABASE_URL'), '');
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->runScript("CREATE TABLE notes (id {$this->id()}, title VARCHAR(5) UNIQUE, place SMALLINT)");
        $this->database->runScript(
            'CREATE TABLE note_links (note_id INTEGER NOT NULL, FOREIGN KEY (note_id) REFERENCES notes (id))',
        );
        $this->database->run("INSERT INTO notes (title) VALUES ('Read')");
        $this->database->run('INSERT INTO note_links (note_id) VALUES (1)');
    }

    #[TestWith(["INSERT INTO notes (title) VALUES ('Read')", 'Another row already has one of these values.'])]
    #[TestWith(['DELETE FROM notes WHERE id = 1', 'Another row depends on this one, or the row that it names does not '
        . 'exist.'])]
    #[TestWith(['INSERT INTO note_links (note_id) VALUES (9)', 'Another row depends on this one, or the row that it '
        . 'names does not exist.'])]
    #[TestWith(["INSERT INTO notes (title) VALUES ('Written')", 'A value does not fit its column, such as a number or '
        . 'a text too large for it.'])]
    #[TestWith(['INSERT INTO notes (place) VALUES (70000)', 'A value does not fit its column, such as a number or a '
        . 'text too large for it.'])]
    public function testARowThatTheServerRefusesIsAConflict(string $sql, string $detail): void
    {
        $failure = $this->failure($sql);

        self::assertInstanceOf(RefusedException::class, $failure);
        self::assertSame($detail, $failure->getMessage());
    }

    public function testAFaultOfTheCodeIsNoConflict(): void
    {
        self::assertInstanceOf(PDOException::class, $this->failure('SELECT none FROM notes'));
    }

    private function failure(string $sql): Throwable
    {
        try {
            $this->database->run($sql);
        } catch (PDOException $error) {
            return DatabaseFailure::of($error);
        }

        self::fail('The server accepts the statement.');
    }
}
