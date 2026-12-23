<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Closure;
use LogicException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Console\TableSql;
use Orbel\Database\Database;
use Orbel\Idempotency\Attempt;
use Orbel\Idempotency\Keys;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\IdempotentNotes;
use Orbel\Tests\Fixtures\Processes;
use Override;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A request that its client sends twice, the same on each engine.
 */
abstract class IdempotencyContract extends SqlTestCase
{
    private const array KEY = ['Idempotency-Key' => '"8e03978e-40d5-43e8-bc93-6894a57f9324"'];

    abstract protected static function url(): string;

    #[Override]
    protected static function open(): Database
    {
        return Database::open(static::url(), '');
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->runScript("CREATE TABLE notes (id {$this->id()}, title VARCHAR(20))");
        $this->database->runScript(new TableSql($this->database->dialect())->idempotencyKeys());
    }

    public function testAMissingTableIsNamed(): void
    {
        $keys = new Keys($this->database, 60);
        $keys->check();
        $this->database->runScript('DROP TABLE idempotency_keys');

        $this->expectException(LogicException::class);

        $keys->check();
    }

    public function testAnAnswerBeyond64KilobytesIsKept(): void
    {
        $keys = new Keys($this->database, 60);
        $attempt = Attempt::of(new ServerRequest('POST', '/', self::KEY));
        $keys->claim($attempt);
        $body = str_repeat('a', 70_000);
        $keys->keep($attempt, static fn(): Response => new Response(200, [], $body));

        self::assertSame($body, (string) $keys->claim($attempt)?->response()->getBody());
    }

    public function testTheSameRequestGetsTheFirstAnswerAndWritesOnce(): void
    {
        $first = $this->client()->post('/notes', ['a' => 1], self::KEY)->assertCreated();
        $again = $this->client()->post('/notes', ['a' => 1], self::KEY)->assertCreated();

        self::assertSame(['/notes/1', '"1"'], [$again->header('Location'), $again->header('ETag')]);
        self::assertSame($first->json(), $again->json());
        self::assertSame(['', 'true'], array_map(
            static fn(TestResponse $answer): string => $answer->header('Idempotent-Replayed'),
            [$first, $again],
        ));
        self::assertSame(1, $this->notes());
    }

    public function testTheKeyIsTheSameWithoutItsQuotes(): void
    {
        $this->client()->post('/notes', headers: self::KEY)->assertHeader('Location', '/notes/1');
        $bare = ['Idempotency-Key' => trim(self::KEY['Idempotency-Key'], '"')];

        $this->client()->post('/notes', headers: $bare)->assertHeader('Location', '/notes/1');
    }

    /**
     * @param array<string, string> $headers
     */
    #[TestWith(['POST', ['Idempotency-Key' => 'other']])]
    #[TestWith(['POST', self::KEY + ['Authorization' => 'Bearer other']])]
    #[TestWith(['PATCH', self::KEY])]
    public function testAnotherKeyClientOrMethodIsAnotherRequest(string $method, array $headers): void
    {
        $this->client()->post('/notes', headers: self::KEY)->assertHeader('Location', '/notes/1');
        $answer = $method === 'POST'
            ? $this->client()->post('/notes', headers: $headers)
            : $this->client()->patch('/notes', headers: $headers);

        $answer->assertHeader('Location', '/notes/2');
    }

    #[TestWith(['/notes', ['a' => 2]])]
    #[TestWith(['/notes?urgent=1', ['a' => 1]])]
    public function testAKeyOfAnotherRequestIsRefused(string $uri, mixed $json): void
    {
        $this->client()->post('/notes', ['a' => 1], self::KEY);

        $this->client()->post($uri, (array) $json, self::KEY)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('detail', 'This Idempotency-Key came with another request: send a new one.');
        self::assertSame(1, $this->notes());
    }

    public function testTheSameRequestIsRefusedWhileTheFirstOneRuns(): void
    {
        $second = null;
        $other = new TestClient(IdempotentNotes::on(static::open()));
        $this->client(static function () use ($other, &$second): void {
            $second = $other->post('/notes', headers: self::KEY);
        })->post('/notes', headers: self::KEY)->assertCreated();

        self::assertInstanceOf(TestResponse::class, $second);
        self::assertEqualsWithDelta(60, (int) $second->header('Retry-After'), 2);
        $second->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath(
                'detail',
                'The first request with this Idempotency-Key still runs. Try again in a moment.',
            );
        self::assertSame(1, $this->notes());
    }

    /**
     * An error thrown and an answer are the same: nothing is written, and the key serves again.
     */
    #[TestWith(['/failures', 500, ''])]
    #[TestWith(['/outages', 503, 'outage'])]
    public function testAnErrorOfTheServerIsNeverKept(string $uri, int $status, string $why): void
    {
        $answer = $this->client()->post($uri, headers: self::KEY)->assertStatus($status);
        $this->client()->post($uri, headers: self::KEY)->assertStatus($status);

        self::assertSame($why, $answer->header('X-Why'));
        self::assertSame([0, 0], [$this->notes(), $this->keys()]);
    }

    public function testAKeyThatACrashLeftServesAgainAfterItsLease(): void
    {
        $this->client()->post('/notes', headers: self::KEY);
        $this->database->run("UPDATE idempotency_keys SET response = '', owner = 'gone'");
        $this->database->run('UPDATE idempotency_keys SET expires_at = ?', [time() + 40]);
        $left = $this->client()->post('/notes', headers: self::KEY)->assertStatus(409)->header('Retry-After');
        self::assertEqualsWithDelta(40, (int) $left, 2);
        $this->database->run('UPDATE idempotency_keys SET expires_at = ?', [time()]);

        $this->client()->post('/notes', headers: self::KEY)->assertHeader('Location', '/notes/2');
    }

    public function testTwentyRequestsAtOnceWriteOneNote(): void
    {
        $script = dirname(__DIR__) . '/Fixtures/idempotent-post.php';
        $start = (string) (microtime(true) + 1);
        $exits = Processes::exits([PHP_BINARY, $script, static::url(), $start], 20);

        self::assertSame(array_fill(0, 20, 0), $exits);
        self::assertSame([1, 1], [$this->notes(), $this->keys()]);
    }

    /**
     * @param (Closure(): mixed)|null $before
     */
    private function client(?Closure $before = null): TestClient
    {
        return new TestClient(IdempotentNotes::on($this->database, $before));
    }

    private function notes(): int
    {
        return IdempotentNotes::count($this->database);
    }

    private function keys(): int
    {
        return count($this->database->select('SELECT id FROM idempotency_keys'));
    }
}
