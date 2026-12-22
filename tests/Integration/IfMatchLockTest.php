<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * A conditional write reads, checks and writes under the lock of its resource, in the storage folder of the
 * project, which every worker of the machine shares: of two writes with the same `If-Match`, the second reads what
 * the first wrote.
 */
final class IfMatchLockTest extends TestCase
{
    private string $project;

    private TestClient $client;

    /** @var list<bool> */
    private array $locked = [];

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-locks-' . bin2hex(random_bytes(4));
        Folders::create($this->project . '/storage/cache/locks', Folders::PRIVATE_FOLDER);
        $app = Application::create($this->project);
        $app->routes(function (Router $router): void {
            $router->version(1, $this->routes(...));
            $router->version(2, $this->routes(...));
        });
        $this->client = new TestClient($app);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testAConditionalWriteReadsAndWritesUnderTheLockOfItsResource(): void
    {
        $tag = $this->client->get('/v1/notes/1')->header('ETag');
        $this->locked = [];

        self::assertSame(200, $this->write('/v1/notes/01/', ['If-Match' => $tag]));
        self::assertSame([true, true], $this->locked, 'the GET and the write of any path to the resource');
    }

    public function testEveryVersionOfTheResourceTakesItsLock(): void
    {
        $tag = $this->client->get('/v2/notes/1')->header('ETag');
        $this->locked = [];

        self::assertSame(200, $this->write('/v2/notes/1', ['If-Match' => $tag]));
        self::assertSame([true, true], $this->locked);
    }

    public function testAWriteWithoutAConditionTakesNoLock(): void
    {
        self::assertSame(200, $this->write('/v1/notes/1', []));
        self::assertSame([false], $this->locked);
    }

    /**
     * Each route of `/notes/{id}`, in each version, records whether it runs under the lock of note 1.
     */
    private function routes(Router $router): void
    {
        $router->get('/notes/{id}', fn(): array => $this->probe(['state' => 'stored']));
        $router->patch('/notes/{note_id}', fn(): array => $this->probe(['state' => 'changed']));
    }

    /**
     * @param array<string, string> $headers
     */
    private function write(string $path, array $headers): int
    {
        return $this->client->request('PATCH', $path, [], $headers)->status();
    }

    /**
     * Records in `$locked` whether another worker would wait for the lock of note 1, then answers.
     *
     * @param array<string, string> $answer
     *
     * @return array<string, string>
     */
    private function probe(array $answer): array
    {
        $stripe = substr(hash('xxh128', "/notes/{}\0" . 1), 0, 2);
        $file = sprintf('%s/storage/cache/locks/%s.lock', $this->project, $stripe);
        $handle = Files::attempt(static fn() => fopen($file, 'c'), 'open the lock');
        $this->locked[] = !flock($handle, LOCK_EX | LOCK_NB);
        Files::attempt(static fn(): bool => fclose($handle), 'close the lock');

        return $answer;
    }
}
