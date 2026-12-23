<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Commands\AboutCommand;
use Orbel\Console\Commands\CacheClearCommand;
use Orbel\Console\Commands\DbSeedCommand;
use Orbel\Console\Commands\MigrateCommand;
use Orbel\Console\Commands\MigrateStatusCommand;
use Orbel\Console\Commands\OpenApiCommand;
use Orbel\Console\Commands\RoutesCommand;
use Orbel\Foundation\Version;
use Orbel\Tests\Fixtures\CommandRun;
use Orbel\Tests\Fixtures\ProjectTestCase;

/**
 * The commands that read or change a project as it runs.
 */
final class ProjectCommandsTest extends ProjectTestCase
{
    public function testAboutShowsTheVersionsAndTheSettings(): void
    {
        $this->write('.env', "APP_ENV=local\nAPP_DEBUG=true\n");
        $about = new AboutCommand($this->project);

        self::assertSame([
            'orbel' => Version::ofCore(),
            'php' => PHP_VERSION,
            'environment' => 'local',
            'debug' => true,
            'database' => 'sqlite',
            'routes' => 12,
        ], self::json($about));
        self::assertStringContainsString("debug        yes\n", CommandRun::passed($about, []));
    }

    public function testRoutesAreListedInTheirOrder(): void
    {
        $routes = new RoutesCommand($this->project);
        $lines = explode("\n", CommandRun::passed($routes, []));
        $listed = self::json($routes)['routes'] ?? null;

        self::assertMatchesRegularExpression('/^METHOD +PATH +VERSION +HANDLER +SUMMARY$/', $lines[0]);
        self::assertMatchesRegularExpression(
            '#^GET +/v1/books +1 +Orbel.*BookController::list +List the books$#',
            $lines[1] ?? '',
        );
        self::assertIsArray($listed);
        self::assertCount(12, $listed);
        self::assertSame(
            ['method', 'path', 'version', 'handler', 'summary', 'tool', 'input'],
            array_keys((array) ($listed[0] ?? null)),
        );
    }

    public function testMigrationsAreListedThenAppliedOnce(): void
    {
        [$migrate, $status] = [new MigrateCommand($this->project), new MigrateStatusCommand($this->project)];
        $file = '0001_create_books.sql';

        self::assertSame(
            ['migrations' => [['name' => $file, 'applied_at' => null]]],
            self::json($status),
        );
        self::assertSame("Applied: {$file}\n", CommandRun::passed($migrate, []));
        self::assertSame("Nothing to migrate.\n", CommandRun::passed($migrate, []));
        self::assertSame(['applied' => []], self::json($migrate));
        self::assertMatchesRegularExpression('/^0001_create_books\.sql  \d{4}-/', CommandRun::passed($status, []));
        unlink($this->project . '/database/migrations/' . $file);
        self::assertSame("No migration in database/migrations.\n", CommandRun::passed($status, []));
    }

    public function testTheSeedsAddTheirRows(): void
    {
        CommandRun::passed(new MigrateCommand($this->project), []);
        $seed = new DbSeedCommand($this->project);

        self::assertSame("Rows added: books: 3\n", CommandRun::passed($seed, []));
        $routes = str_replace("\n    ->seeds('books')", '', $this->contents('bootstrap/routes.php'));
        $this->write('bootstrap/routes.php', $routes);
        self::assertSame(
            "Nothing to seed: name a file of database/seeds in bootstrap/routes.php, ->seeds('users').\n",
            CommandRun::passed($seed, []),
        );
    }

    public function testTheCacheIsCleared(): void
    {
        $clear = new CacheClearCommand($this->project);

        self::assertSame("Cache cleared.\n", CommandRun::passed($clear, []));
        self::assertSame(['cleared' => true], self::json($clear));
    }

    public function testTheDocumentIsPrintedOrWritten(): void
    {
        $command = new OpenApiCommand($this->project);
        $file = $this->project . '/openapi.json';
        $printed = CommandRun::passed($command, []);

        self::assertStringStartsWith("{\n    \"openapi\": \"3.1.0\"", $printed);
        self::assertSame("Written: {$file}\n", CommandRun::passed($command, ['--output=' . $file]));
        self::assertSame($printed, $this->contents('openapi.json'));
    }
}
