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
        $source = $this->basePath . '/.ai/skills';

        if (!is_dir($source)) {
            throw new RuntimeException('No .ai/skills folder in the project.');
        }

        $skills = Folders::files($source);
        $files = [];

        foreach (self::TARGETS as $target) {
            foreach ($skills as $relative) {
                $files[] = $this->copy($source . '/' . $relative, $target . '/' . $relative);
            }
        }

        $text = sprintf('Installed %d skill files in %s.', count($files), implode(' and ', self::TARGETS));
        $output->result($arguments, ['files' => $files], $text);

        return 0;
    }

    private function copy(string $file, string $relative): string
    {
        Files::copy($file, $this->basePath . '/' . $relative);

        return $relative;
    }
}
