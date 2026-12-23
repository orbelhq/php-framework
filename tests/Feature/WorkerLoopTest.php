<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Closure;
use LogicException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cache\Cache;
use Orbel\Database\Database;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Foundation\WorkerRunner;
use Orbel\Log\Logger;
use Orbel\Tests\Fixtures\IdempotentNotes;
use Orbel\Tests\Fixtures\LosableServer;
use Override;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * The worker of a server that hands over PSR-7 requests, such as RoadRunner. Each test has its own process, whose
 * settings of PHP the worker changes.
 */
final class WorkerLoopTest extends TestCase
{
    private string $folder;

    private LosableServer $server;

    /** @var list<int> */
    private array $sent = [];

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-loop-' . bin2hex(random_bytes(4));
        Folders::create($this->folder, Folders::PRIVATE_FOLDER);
        $this->server = new LosableServer($this->folder . '/database.sqlite');
        $database = $this->server->database();
        $database->runScript('CREATE TABLE notes (id INTEGER PRIMARY KEY, title TEXT)');
        $database->runScript(IdempotentNotes::TABLE);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    #[RunInSeparateProcess]
    public function testItServesUntilTheServerGivesNoMoreRequest(): void
    {
        $this->serve($this->app(), 3);

        self::assertSame([201, 201, 201], $this->sent);
        self::assertSame('0', ini_get('display_errors'));
    }

    #[RunInSeparateProcess]
    public function testTheServerAloneEndsTheWorkerWhateverMaxRequestsSays(): void
    {
        $this->serve($this->app(['MAX_REQUESTS' => '2']), 3);

        self::assertSame([201, 201, 201], $this->sent);
    }

    #[RunInSeparateProcess]
    public function testAMalformedRequestAnswers400AndTheWorkerServesTheNext(): void
    {
        $urls = ['http://localhost:99999/notes', 'http://localhost/nope'];
        $next = static function () use (&$urls): ?ServerRequestInterface {
            $url = array_shift($urls);

            return $url === null ? null : new ServerRequest('GET', $url);
        };
        $bodies = [];
        $send = static function (ResponseInterface $response) use (&$bodies): void {
            $bodies[$response->getStatusCode()] = (string) $response->getBody();
        };

        new WorkerRunner($this->app())->serve($next, $send);

        self::assertSame([400, 404], array_keys($bodies));
        self::assertStringContainsString('"detail":"The request is malformed."', $bodies[400]);
    }

    #[RunInSeparateProcess]
    public function testTheConnectionIsCheckedBeforeEachRequest(): void
    {
        $this->serve($this->app(), 3, function (): void {
            $this->server->last->isLost = true;
        });

        self::assertSame([201, 201, 201], $this->sent);
    }

    #[RunInSeparateProcess]
    public function testItPrunesTheKeysAndLogsADatabaseThatDoesNot(): void
    {
        $app = $this->app();
        $database = $app->container->make(Database::class);
        $this->serve($app, 1, static function () use ($database): void {
            $database->run('UPDATE idempotency_keys SET expires_at = 0');
        });
        self::assertSame([], $database->select('SELECT id FROM idempotency_keys'));

        $app->container->make(Cache::class)->clear();
        $this->serve($app, 1, static fn() => $database->runScript('DROP TABLE idempotency_keys'));
        $log = Files::contents($this->folder . '/log');
        self::assertStringContainsString('ERROR The cache could not be pruned: SQLSTATE', $log);
    }

    #[RunInSeparateProcess]
    public function testItDoesNotStartWithoutTheTableOfItsKeys(): void
    {
        $app = $this->app();
        $app->container->make(Database::class)->runScript('DROP TABLE idempotency_keys');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('run orbel make migration idempotency, then orbel migrate.');

        $this->serve($app, 1);
    }

    /**
     * @param (Closure(): mixed)|null $after runs once a response is sent
     */
    private function serve(Application $app, int $count, ?Closure $after = null): void
    {
        $next = static function () use (&$count): ?ServerRequestInterface {
            $headers = ['Idempotency-Key' => bin2hex(random_bytes(4))];

            return $count-- > 0 ? new ServerRequest('POST', 'http://localhost/notes', $headers) : null;
        };

        new WorkerRunner($app)->serve($next, function (ResponseInterface $response) use ($after): void {
            $this->sent[] = $response->getStatusCode();

            if ($after !== null) {
                $after();
            }
        });
    }

    /**
     * @param array<string, string> $settings
     */
    private function app(array $settings = []): Application
    {
        $settings += ['CACHE_PATH' => $this->folder . '/cache'];
        $app = IdempotentNotes::on($this->server->database(), settings: $settings);
        $app->container->instance(LoggerInterface::class, new Logger('error', $this->folder . '/log'));

        return $app;
    }
}
