<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\Command;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * A test of commands in a project of its own, a copy of the routes and the tables of `Shop`.
 */
abstract class ProjectTestCase extends TestCase
{
    protected string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-project-' . bin2hex(random_bytes(4));

        foreach (Folders::files(__DIR__ . '/Shop') as $file) {
            $this->write($file, Files::contents(__DIR__ . '/Shop/' . $file));
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    protected function write(string $file, string $contents): void
    {
        Folders::create(dirname($this->project . '/' . $file), Folders::PRIVATE_FOLDER);
        Files::write($this->project . '/' . $file, $contents);
    }

    protected function contents(string $file): string
    {
        return Files::contents($this->project . '/' . $file);
    }

    /**
     * What a command printed as JSON, once it passed.
     *
     * @param list<string> $argv
     *
     * @return array<array-key, mixed>
     */
    protected static function json(Command $command, array $argv = []): array
    {
        /** @var array<array-key, mixed> */
        return json_decode(CommandRun::passed($command, [...$argv, '--json']), true, flags: JSON_THROW_ON_ERROR);
    }
}
