<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use GlobIterator;
use Orbel\Cache\Cache;
use Orbel\Console\Commands\AboutCommand;
use Orbel\Console\Commands\CacheClearCommand;
use Orbel\Console\Commands\CachePruneCommand;
use Orbel\Console\Commands\DbResetCommand;
use Orbel\Console\Commands\DbSeedCommand;
use Orbel\Console\Commands\MigrateCommand;
use Orbel\Console\Commands\MigrateStatusCommand;
use Orbel\Console\Commands\OpenApiCommand;
use Orbel\Console\Commands\RoutesCommand;
use Orbel\Foundation\Version;
use Orbel\Session\CachedSessions;
use Orbel\Session\Sessions;
use Orbel\Tests\Fixtures\CommandRun;
use Orbel\Tests\Fixtures\ProjectTestCase;
use Orbel\Tests\Fixtures\UndeletableEntry;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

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
            '#^GET +/v1/books +1 +App.*BookController::list +List the books$#',
            $lines[1] ?? '',
        );
        self::assertIsArray($listed);
        self::assertCount(12, $listed);
        self::assertSame(
            ['method', 'path', 'version', 'handler', 'summary', 'tool', 'input'],
            array_keys((array) ($listed[0] ?? null)),
        );
    }

    public function testAnEntryWhoseVersionIsNotOpenIsNamed(): void
    {
        $routes = new RoutesCommand($this->project);
        $this->write('src/Books/BookV3Routes.php', '');

        self::assertSame(['App\Books\BookV3Routes'], self::json($routes)['pending'] ?? null);
        self::assertStringEndsWith(
            "\nNot served, as its version is not open: App\Books\BookV3Routes\n",
            CommandRun::passed($routes, []),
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
        unlink($this->project . '/database/seeds/0001_books.php');
        self::assertSame(
            "Nothing to seed: write a file of database/seeds with orbel make seed users.\n",
            CommandRun::passed($seed, []),
        );
    }

    public function testTheSeedsRunInTheOrderOfTheirNamesOrInTheOneThatTheProjectGives(): void
    {
        unlink($this->project . '/database/seeds/0001_books.php');
        $this->write('database/seeds/0010_orders.php', self::seedOf('orders'));
        $this->write('database/seeds/0002_users.php', self::seedOf('users'));
        $seed = new DbSeedCommand($this->project);

        self::assertSame("Rows added: users: 1, orders: 1\n", CommandRun::passed($seed, []));
        $this->write('bootstrap/app.php', "<?php\n\nreturn static fn(\$app) => \$app->seeds('0010_orders');\n");
        self::assertSame("Rows added: orders: 1\n", CommandRun::passed($seed, []));
    }

    public function testTheDatabaseIsErasedAndMigratedAgain(): void
    {
        $this->write('.env', "APP_ENV=local\n");
        [$reset, $seed] = [new DbResetCommand($this->project), new DbSeedCommand($this->project)];
        $done = "Erased the database.\nApplied: 0001_create_books.sql\n";

        self::assertSame($done, CommandRun::passed($reset, []));
        CommandRun::passed($seed, []);
        self::assertSame(['applied' => ['0001_create_books.sql']], self::json($reset));
        self::assertSame("Rows added: books: 3\n", CommandRun::passed($seed, []));
        unlink($this->project . '/database/migrations/0001_create_books.sql');
        self::assertSame("Erased the database.\nNothing to migrate.\n", CommandRun::passed($reset, []));
    }

    #[TestWith(['', 'production'])]
    #[TestWith(["APP_ENV=staging\n", 'staging'])]
    public function testTheDatabaseOfAServerIsNotErased(string $settings, string $environment): void
    {
        $this->write('.env', $settings);
        CommandRun::passed(new MigrateCommand($this->project), []);

        try {
            CommandRun::of(new DbResetCommand($this->project), []);
            self::fail('The rows of a server would be lost.');
        } catch (RuntimeException $error) {
            self::assertStringEndsWith("testing only, not \"{$environment}\".", $error->getMessage());
        }

        self::assertSame("Nothing to migrate.\n", CommandRun::passed(new MigrateCommand($this->project), []));
    }

    public function testTheCacheIsCleared(): void
    {
        $clear = new CacheClearCommand($this->project);

        self::assertSame("Cache cleared.\n", CommandRun::passed($clear, []));
        self::assertSame(['cleared' => true], self::json($clear));
    }

    public function testTheCacheIsPrunedAndItsSessionsStay(): void
    {
        $cache = new Cache($this->project . '/storage/cache');
        $session = new Sessions(new CachedSessions($cache))->start('7', []);
        $cache->set('old', 1, 1);
        $count = fn(): int => iterator_count(
            new GlobIterator($this->project . '/storage/cache/*.cache'),
        );
        self::assertSame(2, $count());
        time_sleep_until(time() + 2);
        $prune = new CachePruneCommand($this->project);

        self::assertSame("Expired entries deleted.\n", CommandRun::passed($prune, []));
        self::assertSame(['pruned' => true], self::json($prune));
        self::assertSame(1, $count());
        self::assertNotNull(new Sessions(new CachedSessions($cache))->find($session->token));
    }

    public function testAnEntryThatStaysFailsThePrune(): void
    {
        $prune = new CachePruneCommand($this->project);

        UndeletableEntry::in($this->project . '/storage/cache', static function () use ($prune): void {
            $run = CommandRun::of($prune, []);
            self::assertSame([1, "Some entries of the cache could not be read or deleted.\n"], [$run[0], $run[1]]);
        });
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

    /**
     * A seed that adds one row under a name.
     */
    private static function seedOf(string $name): string
    {
        $add = "\$seeder->add('{$name}', 1, static fn() => null)";

        return "<?php\n\nreturn static fn(Orbel\\Data\\Seeder \$seeder) => {$add};\n";
    }
}
