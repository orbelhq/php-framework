<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Cache\Cache;
use Orbel\Cache\Entry;
use Orbel\Cache\Expiring;
use Orbel\Console\Commands\CachePruneCommand;
use Orbel\Console\Commands\OpenApiCommand;
use Orbel\Console\Commands\RoutesCommand;
use Orbel\Console\Commands\ServeCommand;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\AppLoader;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\CommandRun;
use Orbel\Tests\Fixtures\ProjectFile;
use Orbel\Tests\Fixtures\RecordingRunner;
use Orbel\Tests\Fixtures\UndeletableEntry;
use Override;
use PHPUnit\Framework\TestCase;

final class ToolCommandsTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-tools-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', recursive: true);
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes("\$router->get('/ping', static fn (): array => [])->summary('Ping');"),
        );
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testOpenApiPrintsOrWritesTheDocument(): void
    {
        $openApi = new OpenApiCommand(new AppLoader($this->project));
        $printed = CommandRun::of($openApi, [])[1];
        $document = Json::decode($printed);
        $file = $this->project . '/openapi.json';

        self::assertSame('3.1.0', $document['openapi'] ?? null);
        self::assertStringContainsString("\n        \"/v1/ping\": {\n", $printed);
        self::assertSame(
            [0, '{"written":"' . $file . '"}' . "\n"],
            CommandRun::of($openApi, ['--output=' . $file, '--json']),
        );
        self::assertSame($document, Json::decode((string) file_get_contents($file)));
    }

    public function testCachePruneDeletesOnlyTheExpiredEntries(): void
    {
        $cache = new Cache($this->project . '/storage/cache');
        $cache->set('live', 'value');
        $expired = sprintf('%s/storage/cache/%s.cache', $this->project, hash('sha256', 'old'));
        Files::write($expired, new Entry('old', new Expiring('value', time() - 1))->encode());

        $printed = CommandRun::of(new CachePruneCommand($this->project), []);

        self::assertSame([0, "Expired cache entries deleted.\n"], $printed);
        self::assertFileDoesNotExist($expired);
        self::assertSame('value', $cache->get('live'));
    }

    public function testCachePruneAnswersAsJson(): void
    {
        self::assertSame(
            [0, '{"pruned":true}' . "\n"],
            CommandRun::of(new CachePruneCommand($this->project), ['--json']),
        );
    }

    public function testCachePruneOfAProjectWithoutCacheDeletesNothing(): void
    {
        self::assertSame(
            [0, "Expired cache entries deleted.\n"],
            CommandRun::of(new CachePruneCommand($this->project), []),
        );
        self::assertDirectoryDoesNotExist($this->project . '/storage/cache');
    }

    public function testCachePruneFailsWhenAnEntryIsLeft(): void
    {
        $prune = new CachePruneCommand($this->project);
        [$printed, $json] = UndeletableEntry::in($this->project . '/storage/cache', fn(): array => [
            CommandRun::of($prune, []),
            CommandRun::of($prune, ['--json']),
        ]);

        self::assertSame([1, "Some expired cache entries are left for the next run.\n"], $printed);
        self::assertSame([1, '{"pruned":false}' . "\n"], $json);
    }

    public function testRoutesAreListedAsATable(): void
    {
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes(
                "\$router->get('/ping', static fn (): array => [])->summary('Ping');",
                "\$router->put('/users/{id}', [Orbel\\Tests\\Fixtures\\UserController::class, 'show']);",
            ),
        );

        self::assertSame(
            [
                0,
                "METHOD  PATH            VERSION  HANDLER                                   SUMMARY\n"
                . "GET     /v1/ping        1        Closure                                   Ping\n"
                . "PUT     /v1/users/{id}  1        Orbel\\Tests\\Fixtures\\UserController@show\n",
            ],
            CommandRun::of(new RoutesCommand(new AppLoader($this->project)), []),
        );
    }

    public function testOpenApiReportsAFileItCannotWrite(): void
    {
        mkdir($this->project . '/openapi.json');
        $file = $this->project . '/openapi.json';

        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot write "%s": ', $file));
        CommandRun::of(new OpenApiCommand(new AppLoader($this->project)), ['--output=' . $file]);
    }

    public function testServeStartsThePhpServerOnTheGivenAddress(): void
    {
        $runner = new RecordingRunner();

        self::assertSame(
            [0, "Orbel API on http://0.0.0.0:8080 (Ctrl+C to stop)\n"],
            CommandRun::of(new ServeCommand($runner), ['--host=0.0.0.0', '--port=8080']),
        );
        self::assertSame(
            [[PHP_BINARY, '-S', '0.0.0.0:8080', '-t', 'public', 'public/index.php']],
            $runner->streamed,
        );
    }
}
