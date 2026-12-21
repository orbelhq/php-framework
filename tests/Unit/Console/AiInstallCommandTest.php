<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Arguments;
use Orbel\Console\Commands\AiInstallCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Http\Json;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AiInstallCommandTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-ai-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/.ai/skills/orbel-endpoint/references', 0o755, true);
        file_put_contents($this->project . '/.ai/skills/orbel-endpoint/SKILL.md', "---\nname: orbel-endpoint\n---\n");
        file_put_contents($this->project . '/.ai/skills/orbel-endpoint/references/route.md', 'route');
    }

    #[Override]
    protected function tearDown(): void
    {
        Files::removeTree($this->project);
    }

    public function testCopiesEverySkillFileToEachAgentFolder(): void
    {
        $printed = Json::decode($this->install(['--json']));

        self::assertSame([
            '.claude/skills/orbel-endpoint/SKILL.md',
            '.claude/skills/orbel-endpoint/references/route.md',
            '.agents/skills/orbel-endpoint/SKILL.md',
            '.agents/skills/orbel-endpoint/references/route.md',
        ], $printed['files']);
        self::assertFileEquals(
            $this->project . '/.ai/skills/orbel-endpoint/SKILL.md',
            $this->project . '/.agents/skills/orbel-endpoint/SKILL.md',
        );
    }

    public function testReplacesAnOlderCopy(): void
    {
        $this->install([]);
        file_put_contents($this->project . '/.ai/skills/orbel-endpoint/SKILL.md', 'updated');

        self::assertSame("Installed 4 skill files in .claude/skills and .agents/skills.\n", $this->install([]));
        self::assertStringEqualsFile($this->project . '/.claude/skills/orbel-endpoint/SKILL.md', 'updated');
    }

    public function testFailsWithoutSkills(): void
    {
        Files::removeTree($this->project . '/.ai');

        $this->expectException(RuntimeException::class);
        $this->install([]);
    }

    public function testFailsWhenAnAgentFolderCannotBeWritten(): void
    {
        file_put_contents($this->project . '/.claude', 'a file, not a folder');

        $folder = $this->project . '/.claude/skills/orbel-endpoint';
        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot create the folder "%s": ', $folder));
        $this->install([]);
    }

    /**
     * @param list<string> $argv
     */
    private function install(array $argv): string
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $exitCode = new AiInstallCommand($this->project)->run(Arguments::parse($argv), new Output($stream));
        self::assertSame(0, $exitCode);
        rewind($stream);

        return (string) stream_get_contents($stream);
    }
}
