<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Data\SqlTable;
use Orbel\Data\Storage;
use Orbel\Domain\RefusedException;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Http\HttpException;
use Orbel\Http\Input;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\CollectingLogger;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The limits of the JSON tables, as an application wires them: the unique columns come from its routes.
 */
final class StorageLimitsTest extends TestCase
{
    private string $project;

    private Application $app;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-limits-' . bin2hex(random_bytes(4));
        Folders::create($this->project . '/storage/data', Folders::PRIVATE_FOLDER);
        $this->app = Application::create($this->project);
        $this->app->routes(static function (Router $router): void {
            $router->resource('users', ['email' => 'required|email|unique:users']);
            $router->post('/signup', self::signup(...))->rules(['email' => 'required|email']);
            $router->post('/login', static fn(): null => null)->rules(['email' => 'required|email']);
        });
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testAWriteThatSkipsTheUniqueRuleIsRefusedToo(): void
    {
        $users = $this->app->container->make(Storage::class)->table('users');
        $users->insert(['email' => 'ada@example.com']);

        $this->expectExceptionObject(new RefusedException(SqlTable::CONFLICT));
        $users->insert(['email' => 'ada@example.com']);
    }

    public function testAWriteThatTheTableRefusesAnswers409(): void
    {
        $logger = new CollectingLogger();
        $this->app->container->instance(LoggerInterface::class, $logger);
        $client = new TestClient($this->app);
        $client->post('/signup', ['email' => 'ada@example.com'])->assertStatus(201);

        $client->post('/signup', ['email' => 'ada@example.com'])->assertStatus(409)
            ->assertJsonPath('title', 'Conflict')->assertJsonPath('detail', SqlTable::CONFLICT);
        self::assertSame([], $logger->contexts);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function signup(Storage $storage, Input $input): array
    {
        return $storage->table('users')->insert($input->all());
    }

    public function testAFullTableAnswers507AndLogsWhatToDo(): void
    {
        $logger = new CollectingLogger();
        $this->app->container->instance(LoggerInterface::class, $logger);
        $rows = sprintf('{"1": {"email": "%s"}}', str_repeat('a', 8 * 1024 * 1024));
        file_put_contents($this->project . '/storage/data/users.json', $rows);

        new TestClient($this->app)->post('/users', ['email' => 'ada@example.com'])
            ->assertStatus(507)->assertJsonPath('title', 'Insufficient Storage');

        $error = $logger->contexts[0]['exception'] ?? null;
        self::assertInstanceOf(HttpException::class, $error);
        self::assertSame(
            'The JSON file of "users" would exceed 8 MiB: move its rows to a database with STORAGE_DRIVER=database.',
            $error->getPrevious()?->getMessage(),
        );
    }
}
