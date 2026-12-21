<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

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

        $files = [];

        foreach (self::TARGETS as $target) {
            foreach ($this->skillFiles($source) as $relative => $file) {
                $files[] = $this->copy($file, $target . '/' . $relative);
            }
        }

        $text = sprintf('Installed %d skill files in %s.', count($files), implode(' and ', self::TARGETS));
        $output->result($arguments, ['files' => $files], $text);

        return 0;
    }

    /**
     * @return array<string, string> path relative to `.ai/skills` => absolute path
     */
    private function skillFiles(string $source): array
    {
        $files = [];
        $directory = new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS);
        $iterator = new RecursiveIteratorIterator($directory);

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[substr($file->getPathname(), strlen($source) + 1)] = $file->getPathname();
            }
        }
        ksort($files);

        return $files;
    }

    private function copy(string $file, string $relative): string
    {
        $destination = $this->basePath . '/' . $relative;
        $directory = dirname($destination);

        if ((!is_dir($directory) && !@mkdir($directory, 0o755, true)) || !@copy($file, $destination)) {
            throw new RuntimeException(sprintf('Cannot write %s.', $relative));
        }

        return $relative;
    }
}
