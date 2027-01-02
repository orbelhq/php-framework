<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Connection;

use Closure;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\Replica;
use Orbel\Persistence\Connection\ReplicaUnavailable;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Engine\UnsupportedServer;
use Orbel\Persistence\Failure;
use PHPUnit\Framework\TestCase;

final class ReplicaTest extends TestCase
{
    private const string TOO_OLD = 'The copy of DATABASE_REPLICA_URL cannot be used: it is too old.';

    public function testRefusesACopyThatIsTooOldWhenItAnswersLate(): void
    {
        $read = static fn(): never => self::fail('The old copy answered.');

        self::assertSame(self::TOO_OLD, self::refusal(self::replica(['it is too old']), $read));
    }

    public function testRefusesAServerThatTookThePlaceOfTheCopy(): void
    {
        $read = static fn(): never => throw new UnsupportedServer('it is too old');

        self::assertSame(self::TOO_OLD, self::refusal(self::replica(['']), $read));
    }

    public function testLooksOnlyOnceWhatTheCopyIs(): void
    {
        $replica = self::replica(['', 'it is too old']);

        $refusals = array_map(static fn(): string => self::refusal($replica, static fn(): null => null), [1, 2]);

        self::assertSame(['', ''], $refusals);
    }

    public function testLooksAgainAtACopyThatWasLost(): void
    {
        $replica = self::replica(['', 'it is too old']);
        $lost = new DatabaseError(Failure::ConnectionLost, new SqlError('08006', 'It is gone.'), 'SELECT 1');

        $silence = self::refusal($replica, static fn(): never => throw $lost);

        self::assertSame('The copy of DATABASE_REPLICA_URL does not answer.', $silence);
        self::assertSame(self::TOO_OLD, self::refusal($replica, static fn(): null => null));
    }

    public function testKeepsAnErrorThatIsNotASilence(): void
    {
        $wrong = new DatabaseError(Failure::Other, new SqlError('42P01', 'No such table.'), 'SELECT 1');

        $this->expectExceptionObject($wrong);

        self::replica([''])->during(static fn(): never => throw $wrong);
    }

    public function testReadsACopyThatCanLoseWhatItStored(): void
    {
        $engine = self::createStub(Engine::class);
        $engine->method('open')->willReturn(self::createStub(OpenConnection::class));
        $engine->method('unsafeReason')->willReturn('fsync is off');
        $replica = new Replica(new Connection($engine, Metrics::ofTheProgram()));

        self::assertSame('read', $replica->during(static fn(): string => 'read'));
    }

    /** @param list<string> $reasons one for each look at the server */
    private static function replica(array $reasons): Replica
    {
        $engine = self::createStub(Engine::class);
        $engine->method('open')->willReturn(self::createStub(OpenConnection::class));
        $engine->method('unsupportedReason')->willReturnOnConsecutiveCalls(...$reasons);

        return new Replica(new Connection($engine, Metrics::ofTheProgram()));
    }

    /** @param Closure(): mixed $read */
    private static function refusal(Replica $replica, Closure $read): string
    {
        try {
            $replica->during($read);
        } catch (ReplicaUnavailable $refusal) {
            return $refusal->getMessage();
        }

        return '';
    }
}
