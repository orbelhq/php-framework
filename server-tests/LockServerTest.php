<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Closure;
use Orbel\Data\Table;
use Orbel\Data\Tables;
use Orbel\Database\Database;
use Orbel\Tests\Contracts\Note;
use Orbel\Tests\Contracts\SqlTestCase;
use Override;
use PDOException;

/**
 * What waits while a server holds a row, seen from a second connection.
 */
final class LockServerTest extends SqlTestCase
{
    /** What asks the server to give up on a lock after one second. */
    private const array GIVE_UP = [
        'mysql' => 'SET innodb_lock_wait_timeout = 1',
        'pgsql' => "SET lock_timeout = '1s'",
    ];

    /** The error of a lock that was not given in time: the state of PostgreSQL, the code of MySQL. */
    private const string GIVEN_UP = '/55P03|1205/';

    private const string LINK = 'INSERT INTO note_links (note_id) VALUES (1)';

    /** @var Table<Note> */
    private Table $notes;

    #[Override]
    protected static function open(): Database
    {
        return Database::open((string) getenv('DATABASE_URL'), '');
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->runScript("CREATE TABLE notes (id {$this->id()}, title VARCHAR(20) UNIQUE, pinned BOOLEAN)");
        $this->database->runScript(<<<SQL
            CREATE TABLE note_links (
                id {$this->id()},
                note_id INTEGER NOT NULL,
                FOREIGN KEY (note_id) REFERENCES notes (id)
            )
            SQL);
        $this->notes = new Tables($this->database)->of(Note::class);
        $this->notes->create(['title' => 'Read', 'pinned' => false]);
        $this->database->runScript(self::GIVE_UP[$this->database->driver()] ?? '');
    }

    public function testARuleWaitsForAnotherRuleOnTheSameRow(): void
    {
        $other = new Tables(self::open())->of(Note::class);
        $wait = null;
        $other->change(1, function () use (&$wait): array {
            $wait = $this->hasWaited($this->pin(...));

            return [];
        });

        self::assertTrue($wait);
    }

    public function testARuleThatChangesNothingGivesTheRowOfNow(): void
    {
        $title = $this->database->transaction(function (): string {
            $this->notes->find(1);
            new Tables(self::open())->of(Note::class)->update(1, ['title' => 'Written']);

            return $this->notes->update(1, ['pinned' => false])->title;
        });

        self::assertSame('Written', $title);
    }

    /**
     * A request added a link to the note and is not over; another changes the note. On PostgreSQL it does not wait for
     * the link: two requests that each did both would block each other. MySQL makes it wait.
     */
    public function testARuleWaitsForARowThatRefersToItsOwnOnMysqlOnly(): void
    {
        self::assertSame($this->database->driver() === 'mysql', $this->hasWaitedForALink($this->pin(...)));
    }

    /**
     * Held any less, the row could get a link before it is deleted, and each request would wait for the other.
     */
    public function testADeletionWaitsForARowThatRefersToItsOwn(): void
    {
        self::assertTrue($this->hasWaitedForALink(fn() => $this->notes->delete(1)));
    }

    private function pin(): void
    {
        $this->notes->change(1, static fn(): array => ['pinned' => true]);
    }

    /**
     * @param Closure(): void $write
     */
    private function hasWaitedForALink(Closure $write): bool
    {
        return self::open()->transaction(function (Database $other) use ($write): bool {
            $other->run(self::LINK);

            return $this->hasWaited($write);
        });
    }

    /**
     * @param Closure(): void $write
     */
    private function hasWaited(Closure $write): bool
    {
        try {
            $write();

            return false;
        } catch (PDOException $error) {
            return preg_match(self::GIVEN_UP, $error->getMessage()) === 1 ? true : throw $error;
        }
    }
}
