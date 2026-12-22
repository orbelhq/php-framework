<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Commands\MakeCommand;
use Orbel\Console\Kernel;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\CommandRun;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MakeCommandTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-make-' . bin2hex(random_bytes(4));
        mkdir($this->project);
        copy(dirname(__DIR__, 2) . '/Fixtures/Make/phpstan.neon.dist', $this->project . '/phpstan.neon.dist');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    /**
     * @return array<string, array{'controller'|'middleware'|'command'|'test', string, string, list<string>}>
     */
    public static function kinds(): array
    {
        $map = ['phpstan.neon.dist'];

        return [
            'controller' => ['controller', 'Order', 'src/Orders/Interface/OrderController.php', $map],
            'middleware' => ['middleware', 'RequireAdmin', 'src/Http/RequireAdmin.php', $map],
            'command' => ['command', 'SendReport', 'src/Console/SendReportCommand.php', $map],
            'test' => ['test', 'BlogPost', 'tests/Feature/BlogPostsTest.php', []],
        ];
    }

    /**
     * @param 'controller'|'middleware'|'command'|'test' $kind
     * @param list<string> $listed
     */
    #[DataProvider('kinds')]
    public function testEachKindCreatesValidPhpAtItsPlace(string $kind, string $name, string $file, array $listed): void
    {
        $printed = Json::decode($this->make($kind, [$name, '--json']));

        self::assertSame([$file, ...$listed], $printed['files']);
        exec('php -l ' . escapeshellarg($this->project . '/' . $file), $lint, $exitCode);
        self::assertSame(0, $exitCode);
    }

    public function testAModuleThatTheMapListsLeavesItAsItIs(): void
    {
        $map = "parameters:\n    orbel:\n        modules:\n            App\\Http: []\n";
        file_put_contents($this->project . '/phpstan.neon.dist', $map);

        $printed = Json::decode($this->make('middleware', ['RequireAdmin', '--json']));

        self::assertSame(['src/Http/RequireAdmin.php'], $printed['files']);
        self::assertStringEqualsFile($this->project . '/phpstan.neon.dist', $map);
    }

    public function testTheTestTargetsTheKebabCaseRoute(): void
    {
        $this->make('test', ['BlogPost']);

        self::assertStringContainsString(
            "->get('/v1/blog-posts')",
            (string) file_get_contents($this->project . '/tests/Feature/BlogPostsTest.php'),
        );
    }

    public function testAProjectCommandIsListedOnceDeclaredInComposerJson(): void
    {
        $this->make('command', ['SendReport']);
        require $this->project . '/src/Console/SendReportCommand.php';
        file_put_contents(
            $this->project . '/composer.json',
            Json::encode(['extra' => ['orbel' => ['commands' => ['App\\Console\\SendReportCommand']]]]),
        );
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);

        $exitCode = Kernel::default($this->project, new Output($stream))->run(['orbel', 'send-report', '--json']);

        self::assertSame(0, $exitCode);
        self::assertSame('{"done":true}' . PHP_EOL, stream_get_contents($stream, offset: 0));
    }

    public function testACommandNameKeepsAnAcronymWhole(): void
    {
        $this->make('command', ['SendHTMLReport']);

        $code = (string) file_get_contents($this->project . '/src/Console/SendHTMLReportCommand.php');

        self::assertStringContainsString("return 'send-html-report';", $code);
    }

    public function testAnExistingFileIsNotOverwritten(): void
    {
        $this->make('middleware', ['Audit']);

        $this->expectException(RuntimeException::class);

        $this->make('middleware', ['Audit']);
    }

    #[TestWith(['order'])]
    #[TestWith(["Order\n"])]
    public function testItRejectsAnInvalidName(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make('controller', [$name]);
    }

    /**
     * @param 'controller'|'middleware'|'command'|'test' $kind
     * @param list<string> $argv
     */
    private function make(string $kind, array $argv): string
    {
        return CommandRun::of(new MakeCommand($this->project, $kind), $argv)[1];
    }
}
