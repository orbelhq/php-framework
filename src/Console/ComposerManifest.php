<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\FilesystemException;

/**
 * The `composer.json` of a project.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ComposerManifest
{
    /**
     * @param array<mixed> $manifest
     */
    public function __construct(private array $manifest) {}

    /**
     * @throws FilesystemException when `composer.json` exists and cannot be read
     */
    public static function of(string $basePath): self
    {
        return new self(JsonFile::decoded($basePath . '/composer.json'));
    }

    /**
     * @return list<string> the commands that the project gives Composer, by path from its folder
     */
    public function bin(): array
    {
        $files = array_filter((array) ($this->manifest['bin'] ?? []), is_string(...));

        return array_values(array_map(self::fromRoot(...), $files));
    }

    /**
     * The path without its leading `./`, as a walk of the folder of the project writes it.
     */
    private static function fromRoot(string $file): string
    {
        return preg_replace('#^(?:\./)+#', '', $file) ?? $file;
    }
}
