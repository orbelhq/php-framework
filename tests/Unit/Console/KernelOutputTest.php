<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Kernel;
use Orbel\Console\Output;
use Orbel\Console\PackageCommands;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Version;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\EchoCommand;
use Orbel\Tests\Fixtures\EchoTwiceCommand;
use Orbel\Tests\Fixtures\HelloCommand;
use Override;
use PHPUnit\Framework\TestCase;

final class KernelOutputTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-kernel-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testTheListShowsTheVersionThenOneIndentedLinePerCommand(): void
    {
        $kernel = new Kernel([new HelloCommand('/project'), new EchoCommand('/project')], $this->capture());

        self::assertSame(0, $kernel->run(['orbel']));
        self::assertSame(
            'Orbel ' . Version::ofCore() . PHP_EOL
            . '  hello  Say hello' . PHP_EOL
            . '  echo   Print the arguments' . PHP_EOL,
            $this->printed(),
        );
    }

    public function testTheJsonListGivesTheCommandsAsAList(): void
    {
        $kernel = new Kernel([new HelloCommand('/project')], $this->capture());

        self::assertSame(0, $kernel->run(['orbel', '--json']));
        self::assertSame(
            [
                'version' => Version::ofCore(),
                'commands' => [['name' => 'hello', 'description' => 'Say hello']],
                'error' => null,
            ],
            Json::decode($this->printed()),
        );
    }

    public function testACommandWhoseOutputIsClosedFailsWithoutAnotherError(): void
    {
        $closed = fopen('php://memory', 'r');
        self::assertIsResource($closed);

        self::assertSame(1, new Kernel([new EchoCommand('/project')], new Output($closed))->run(['orbel', 'echo']));
    }

    public function testACommandReceivesOnlyTheArgumentsAfterItsName(): void
    {
        $kernel = new Kernel([new EchoCommand('/project')], $this->capture());

        self::assertSame(0, $kernel->run(['orbel', 'echo', 'one', 'two']));
        self::assertSame('project: one two' . PHP_EOL, $this->printed());
    }

    public function testEveryCommandClassOfTheProjectIsAdded(): void
    {
        $project = $this->directory;
        $this->writeComposer([HelloCommand::class, EchoCommand::class]);
        $kernel = new Kernel(PackageCommands::of($project), $this->capture());

        self::assertSame(0, $kernel->run(['orbel', 'hello']));
        self::assertSame(0, $kernel->run(['orbel', 'echo', 'hi']));
        self::assertSame(
            'Hello from ' . $project . PHP_EOL . basename($project) . ': hi' . PHP_EOL,
            $this->printed(),
        );
    }

    public function testAnEntryThatIsNoCommandStopsTheConsole(): void
    {
        $this->writeComposer([HelloCommand::class, 'stdClass']);
        $this->expectExceptionMessage('extra.orbel.commands: "stdClass" is not a command.');

        Kernel::of($this->directory);
    }

    public function testACommandOfTwoWordsWinsOverTheOneOfItsFirstWord(): void
    {
        $kernel = new Kernel([new EchoCommand('/project'), new EchoTwiceCommand()], $this->capture());

        self::assertSame([0, 0], [$kernel->run(['orbel', 'echo', 'twice', 'a']), $kernel->run(['orbel', 'echo', 'b'])]);
        self::assertSame('aa' . PHP_EOL . 'project: b' . PHP_EOL, $this->printed());
    }

    /**
     * @param list<mixed> $commands
     */
    private function writeComposer(array $commands): void
    {
        mkdir($this->directory);
        $composer = ['extra' => ['orbel' => ['commands' => $commands]]];
        file_put_contents($this->directory . '/composer.json', json_encode($composer));
    }

    /** @var resource */
    private $stream;

    private function capture(): Output
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $this->stream = $stream;

        return new Output($stream);
    }

    private function printed(): string
    {
        rewind($this->stream);

        return (string) stream_get_contents($this->stream);
    }
}
