<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use RuntimeException;

/**
 * Copies the project's skills (`.ai/skills`) to the folders that AI coding agents read.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class AiInstallCommand implements Command
{
    private const array TARGETS = ['.claude/skills', '.agents/skills'];

    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'ai:install';
    }

    #[Override]
    public function description(): string
    {
        return 'Copy the skills of .ai/skills to .claude/skills and .agents/skills';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $source = $this->source();
        $skills = Folders::files($source);
        $install = fn(string $target): array => $this->install($source, $skills, $target);
        $files = array_merge(...array_map($install, self::TARGETS));
        $text = sprintf('Installed %d skill files in %s.', count($files), implode(' and ', self::TARGETS));
        $output->result($arguments, ['files' => $files], $text);

        return 0;
    }

    private function source(): string
    {
        $source = $this->basePath . '/.ai/skills';

        return is_dir($source) ? $source : throw new RuntimeException('No .ai/skills folder in the project.');
    }

    /**
     * Copies each skill file to the target folder.
     *
     * @param list<string> $skills the files of the skills, relative to the source
     *
     * @return list<string> the files written, relative to the project
     */
    private function install(string $source, array $skills, string $target): array
    {
        return array_map(
            fn(string $relative): string => $this->copy($source . '/' . $relative, $target . '/' . $relative),
            $skills,
        );
    }

    private function copy(string $file, string $relative): string
    {
        Files::copy($file, $this->basePath . '/' . $relative);

        return $relative;
    }
}
