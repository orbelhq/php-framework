<?php

declare(strict_types=1);

namespace Orbel\Tests;

use Composer\Autoload\ClassLoader;
use Orbel\Orbel;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\TestCase;

final class OrbelTest extends TestCase
{
    /** @var list<string> */
    private array $before = [];

    #[Override]
    protected function setUp(): void
    {
        $this->before = array_values(array_filter((array) ($_SERVER['argv'] ?? []), is_string(...)));
        putenv('DATABASE_URL=' . TestDatabase::empty('sqlite:')->address);
        putenv('ENVIRONMENT=local');
    }

    #[Override]
    protected function tearDown(): void
    {
        $_SERVER['argv'] = $this->before;
        putenv('DATABASE_URL');
        putenv('ENVIRONMENT');
    }

    public function testStartsTheWordOfTheTerminalWithTheSettingsOfTheEnvironment(): void
    {
        $_SERVER['argv'] = ['console.php', 'migrate'];
        $this->expectOutputRegex('/The tables are up to date\.\n\z/');

        self::assertSame(0, Orbel::command(__DIR__ . '/Witness'));
    }

    public function testAWarningOfTheProjectStaysOutOfTheListOfTheRoutes(): void
    {
        $root = self::projectWithAWarning();

        self::assertJson(self::listOfTheRoutes($root, 'display_errors=1'));
        self::assertStringContainsString('an old line', (string) file_get_contents("{$root}/errors"));
    }

    public function testAProjectThatHidesTheWarningsStillHidesThem(): void
    {
        $root = self::projectWithAWarning();

        self::assertJson(self::listOfTheRoutes($root, 'display_errors=0'));
        self::assertStringNotContainsString('an old line', (string) file_get_contents("{$root}/errors"));
    }

    private static function projectWithAWarning(): string
    {
        $root = NewProject::thatCalls('127.0.0.1');
        $autoload = array_key_first(ClassLoader::getRegisteredLoaders()) . '/autoload.php';
        $program = "<?php trigger_error('an old line', E_USER_WARNING); require '{$autoload}';";
        mkdir("{$root}/vendor");
        file_put_contents("{$root}/vendor/autoload.php", $program);

        return $root;
    }

    private static function listOfTheRoutes(string $root, string $setting): string
    {
        $console = dirname(__DIR__) . '/bin/console.php';
        $command = [PHP_BINARY, '-d', 'log_errors=0', '-d', $setting, $console, 'routes', '--json'];
        $outputs = [1 => ['file', "{$root}/answer", 'w'], 2 => ['file', "{$root}/errors", 'w']];
        $process = proc_open($command, $outputs, $pipes, $root);
        self::assertIsResource($process);
        proc_close($process);

        return (string) file_get_contents("{$root}/answer");
    }
}
