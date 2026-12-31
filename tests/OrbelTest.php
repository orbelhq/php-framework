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
        $root = NewProject::thatCalls('127.0.0.1');
        file_put_contents("{$root}/src/Shop/EntryPoints/ShopRoutes.php", 'echo $unknown;', FILE_APPEND);

        self::assertJson(self::listOfTheRoutes($root));
        self::assertStringContainsString('$unknown', (string) file_get_contents("{$root}/errors"));
    }

    private static function listOfTheRoutes(string $root): string
    {
        $program = sprintf(
            'require %s; exit(Orbel\Orbel::command(%s));',
            var_export(array_key_first(ClassLoader::getRegisteredLoaders()) . '/autoload.php', true),
            var_export($root, true),
        );
        $command = [PHP_BINARY, '-d', 'display_errors=1', '-r', $program, 'routes', '--json'];
        $outputs = [1 => ['file', "{$root}/answer", 'w'], 2 => ['file', "{$root}/errors", 'w']];
        $process = proc_open($command, $outputs, $pipes);
        self::assertIsResource($process);
        proc_close($process);

        return (string) file_get_contents("{$root}/answer");
    }
}
