<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Idempotency;

use LogicException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Database\Database;
use Orbel\Http\HttpException;
use Orbel\Idempotency\Attempt;
use Orbel\Idempotency\Keys;
use Orbel\Tests\Fixtures\IdempotentNotes;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Override;
use PDOException;
use PHPUnit\Framework\TestCase;

final class KeysTest extends TestCase
{
    private Database $database;

    private Keys $keys;

    private Attempt $attempt;

    #[Override]
    protected function setUp(): void
    {
        $this->database = Database::open('sqlite::memory:', '');
        $this->database->runScript(IdempotentNotes::TABLE);
        $this->keys = new Keys($this->database, 60);
        $this->attempt = Attempt::of(new ServerRequest('POST', '/', ['Idempotency-Key' => 'one']));
    }

    public function testAnAnswerOfAnyBytesIsKeptAsItIs(): void
    {
        $this->keys->claim($this->attempt);
        $sent = new Response(202, ['X-A' => ['1', '2']], "\xFF\x00");
        $first = $this->keys->keep($this->attempt, static fn(): Response => $sent);
        $kept = $this->keys->claim($this->attempt)?->response();

        foreach ([$first, $kept] as $answer) {
            self::assertSame(202, $answer?->getStatusCode());
            self::assertSame(['X-A' => ['1', '2']], $answer->getHeaders());
            self::assertSame("\xFF\x00", (string) $answer->getBody());
        }
    }

    public function testAnAnswerIsKeptForItsLifetimeThenDeleted(): void
    {
        $before = time();
        $this->keys->claim($this->attempt);
        self::assertEqualsWithDelta($before + 60, $this->expiry(), 2);
        new Keys($this->database, 900)->keep($this->attempt, static fn(): Response => new Response());
        self::assertEqualsWithDelta($before + 900, $this->expiry(), 2);

        self::prune($this->keys);
        self::assertNotNull($this->keys->claim($this->attempt));
        $this->database->run('UPDATE idempotency_keys SET expires_at = ?', [time()]);
        self::prune($this->keys);
        self::assertSame([], $this->database->select('SELECT id FROM idempotency_keys'));
    }

    public function testAnAttemptThatLostItsKeyDoesNotRun(): void
    {
        $this->keys->claim($this->attempt);
        $this->database->run("UPDATE idempotency_keys SET owner = 'other'");

        try {
            $this->keys->keep($this->attempt, static fn(): never => throw new LogicException('It ran.'));
            self::fail('It has no key.');
        } catch (HttpException $error) {
            self::assertSame(409, $error->status);
        }

        self::assertSame([['owner' => 'other']], $this->database->select('SELECT owner FROM idempotency_keys'));
    }

    public function testAKeyThatTheDatabaseDoesNotGiveBackHidesNoError(): void
    {
        $this->keys->claim($this->attempt);
        $refusal = "CREATE TRIGGER kept BEFORE DELETE ON idempotency_keys BEGIN SELECT RAISE(ABORT, 'no'); END";
        $this->database->runScript($refusal);
        $this->expectExceptionObject(new LogicException('The work failed.'));

        $this->keys->keep($this->attempt, static fn(): never => throw new LogicException('The work failed.'));
    }

    /**
     * SQLite refuses the words that MySQL has to leave a row as it is: they were asked for.
     */
    public function testMysqlLeavesATakenKeyInItsOwnWords(): void
    {
        $server = new MysqlOnSqlite();
        $server->exec(IdempotentNotes::TABLE);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('near "DUPLICATE": syntax error');

        new Keys(new Database($server), 60)->claim($this->attempt);
    }

    private static function prune(Keys $keys): void
    {
        $batches = $keys->pruning();

        while ($batches->valid()) {
            $batches->next();
        }
    }

    private function expiry(): int
    {
        $expiry = $this->database->select('SELECT expires_at FROM idempotency_keys')[0]['expires_at'] ?? null;

        return is_int($expiry) ? $expiry : 0;
    }
}
