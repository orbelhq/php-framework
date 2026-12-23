<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\FilesystemException;

/**
 * The settings with which `orbel check` runs PHPStan: the level max, the strict rules and the Orbel rules, on every
 * file of the code of the project, with its map of modules and its pure
 * namespaces. Nothing else of the project is read; a map that cannot be
 * read is refused by {@see ProjectSettings}, and an extension by {@see PhpstanExtensions}. A name that is not UTF-8
 * reaches PHPStan changed, so it fails, and {@see Bypasses} names it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class PhpstanConfig
{
    public function __construct(private ProjectCode $code, private ModuleMap $modules) {}

    /**
     * The settings in JSON, which NEON reads too; PHPStan expands `%name%` in a value, so each `%` is doubled.
     *
     * @param string $folder the private folder of this run, where PHPStan keeps its cache: a result kept from another
     *                       run, under other settings or another autoloader, would pass a file that fails now
     *
     * @throws FilesystemException when a folder cannot be listed or `composer.json` cannot be read
     */
    public function json(string $folder): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;
        $json = json_encode($this->settings($folder), $flags);

        return str_replace('%', '%%', $json);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws FilesystemException when a folder cannot be listed or `composer.json` cannot be read
     */
    private function settings(string $folder): array
    {
        $modules = $this->modules->read();
        $includes = [
            $this->code->basePath . '/vendor/phpstan/phpstan-strict-rules/rules.neon',
            dirname(__DIR__, 2) . '/extension.neon',
        ];
        $parameters = [
            'level' => 'max',
            'checkMissingOverrideMethodAttribute' => true,
            'paths' => $this->code->paths(),
            'tmpDir' => $folder,
            'orbel' => ['modules' => is_array($modules) ? $modules : [], 'pure' => $this->modules->pure()],
        ];

        return ['includes' => $includes, 'parameters' => $parameters];
    }
}
