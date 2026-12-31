<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Accounts\Notes\Application\NoteView;
use Accounts\Notes\Application\WriteNote;
use Accounts\Notes\Application\WriteNoteInput;
use Accounts\Notes\Domain\Errors\NoteRefused;
use Accounts\Notes\Domain\Note;
use Accounts\Notes\Infrastructure\SqlNoteRepository;
use Accounts\Users\Domain\Errors\EmailAlreadyUsed;
use InvalidArgumentException;
use JsonException;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Console\RunAction;
use Orbel\Persistence\Database;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\RouteTransaction;
use Orbel\Security\Crypt;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RequestOrder\Checkpoints\Domain\Errors\CheckpointRefused;
use RuntimeException;

final class RunActionTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        Reader::ofTheLogs();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRunsAnActionForTheCallerSystem(string $server): void
    {
        $site = new WitnessSite('accounts', TestDatabase::empty($server));

        $said = $site->command('run', 'WriteNote', 'text=hello');

        self::assertMatchesRegularExpression(
            '/\A\{"id":"[^"]+","ownerId":"system","text":"hello"}\z/',
            implode("\n", $said),
        );
        self::assertSame('{"count":1}', self::notes($site));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresNothingWhenTheActionRefuses(string $server): void
    {
        $site = new WitnessSite('accounts', TestDatabase::empty($server));

        try {
            $site->command('run', 'WriteRefusedNote', 'text=hello');
            self::fail('It was accepted.');
        } catch (NoteRefused) {
            self::assertSame('{"count":0}', self::notes($site));
        }
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSaysTheRefusalOfAUniqueKey(string $server): void
    {
        $site = new WitnessSite('accounts', TestDatabase::empty($server));
        $words = ['CreateUser', 'email=ada@example.com', 'password=a password of Ada', 'role=admin'];
        $site->command('run', ...$words);

        $this->expectException(EmailAlreadyUsed::class);

        $site->command('run', ...$words);
    }

    public function testCountsNoLimitOfTheRoute(): void
    {
        $site = new WitnessSite('accounts', TestDatabase::empty('sqlite:'));
        $words = ['password=a password of Ada', 'role=member'];

        $site->command('run', 'CreateUser', 'email=ada@example.com', ...$words);
        $said = $site->command('run', 'CreateUser', 'email=bob@example.com', ...$words);

        self::assertStringStartsWith('{"id":', implode("\n", $said));
    }

    public function testAsksNoGuardAndNoMiddleware(): void
    {
        $logs = Reader::ofTheLogs();
        $site = new WitnessSite('request-order', TestDatabase::empty('sqlite:'));

        self::assertSame(['Done.'], $site->command('run', 'PassCheckpoint', 'outcome=done'));
        self::assertSame(['action'], array_column($logs->lines(), 'checkpoint'));
    }

    public function testSaysTheRefusalOfTheBusiness(): void
    {
        $site = new WitnessSite('request-order', TestDatabase::empty('sqlite:'));

        $this->expectException(CheckpointRefused::class);

        $site->command('run', 'PassCheckpoint', 'outcome=refused');
    }

    public function testRefusesWhenTheSessionsMovedWithoutTheWordMigrate(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('request-order', $base);
        $base->prepare('DELETE FROM session_store');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel migrate');

        $site->command('run', 'PassCheckpoint', 'outcome=done');
    }

    public function testStoresWhatAnActionWithoutARouteSaves(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('accounts', $base);

        self::start($base, new WriteNote(self::notesIn($base)));

        self::assertSame('{"count":1}', self::notes($site));
    }

    public function testOpensNoTransactionWhenTheRouteAsksForNone(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $routes = RouteCollector::in(
            static fn(): Route => Route::post('/v1/notes', WriteNote::class)->outsideTransaction(),
            'NoteRoutes.php',
        )->routes;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A repository works inside of an action that writes');

        self::start($base, new WriteNote(self::notesIn($base)), $routes);
    }

    public function testStoresNothingWhenItCannotShowTheAnswer(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('accounts', $base);
        $write = new WriteNote(self::notesIn($base));
        $action = new readonly class ($write) {
            public function __construct(private WriteNote $write) {}

            public function run(Caller $caller, WriteNoteInput $input): NoteView
            {
                return new NoteView($this->write->run($caller, $input)->id, $caller->id, "\xff");
            }
        };

        try {
            self::start($base, $action);
            self::fail('It was shown.');
        } catch (JsonException) {
            self::assertSame('{"count":0}', self::notes($site));
        }
    }

    public function testRefusesAnActionThatShowsNoViewBeforeItRuns(): void
    {
        $action = new class {
            public function run(Caller $caller): int
            {
                throw new RuntimeException($caller->id);
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('returns a class that extends View, a Page or void (E9)');

        self::start(TestDatabase::empty('sqlite:'), $action);
    }

    #[RunInSeparateProcess]
    public function testGivesItsKeyToAnActionThatEncrypts(): void
    {
        $site = new WitnessSite('accounts', TestDatabase::empty('sqlite:'));
        Crypt::start([]);

        $said = $site->command('run', 'EncryptText', 'text=hello');

        self::assertStringStartsWith('{"encrypted":', implode("\n", $said));
    }

    public function testAsksForTheNameOfAnAction(): void
    {
        $site = new WitnessSite('accounts', TestDatabase::empty('sqlite:'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Write the name of an action, then its fields');

        $site->command('run');
    }

    /** @param list<Route> $routes */
    private static function start(TestDatabase $base, object $action, array $routes = []): void
    {
        $transaction = new RouteTransaction($base->transaction, $base->readSide);

        $build = static fn(string $name): object => $action;

        new RunAction($build, $routes, $transaction, $base->actionFiles, new MovingClock())
            ->run(['TheAction', 'text=hello'], static function (): void {});
    }

    private static function notesIn(TestDatabase $base): SqlNoteRepository
    {
        return new SqlNoteRepository(new Database(
            $base->transaction,
            new Mappings([Note::class]),
            $base->sent,
            $base->files,
        ));
    }

    private static function notes(WitnessSite $site): string
    {
        return $site->call('GET /v1/note-counts?ownerId=system')->content;
    }
}
