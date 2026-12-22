<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\FilesystemException;

/**
 * The `composer.json` of a project, with the packages that Composer installed for it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ComposerManifest
{
    /** The sections of the autoloader: that of the code, then that of the tests. */
    public const array SECTIONS = ['autoload', 'autoload-dev'];

    /**
     * @param array<mixed> $manifest
     * @param array<mixed> $installed `vendor/composer/installed.json`
     */
    public function __construct(private array $manifest, private array $installed = []) {}

    /**
     * The `composer.json` of a project, without its packages.
     *
     * @throws FilesystemException when `composer.json` exists and cannot be read
     */
    public static function of(string $basePath): self
    {
        return new self(JsonFile::decoded($basePath . '/composer.json'));
    }

    /**
     * @throws FilesystemException when `composer.json` or the list of installed packages exists and cannot be read
     */
    public static function withPackages(string $basePath): self
    {
        $installed = JsonFile::decoded($basePath . '/vendor/composer/installed.json');

        return new self(JsonFile::decoded($basePath . '/composer.json'), $installed);
    }

    /**
     * @return list<string> the kinds of the section, such as `psr-4` or `files`
     */
    public function autoloadKinds(string $section): array
    {
        $kinds = array_keys(self::entry($this->manifest, $section));

        return array_values(array_filter($kinds, is_string(...)));
    }

    /**
     * @return array<string, list<string>> each PSR-4 prefix of the section, with its folders
     */
    public function sourceFolders(string $section): array
    {
        $prefixes = self::entry(self::entry($this->manifest, $section), 'psr-4');
        $folders = static fn(mixed $folder): array => array_values(array_filter((array) $folder, is_string(...)));

        return array_map($folders, array_filter($prefixes, is_string(...), ARRAY_FILTER_USE_KEY));
    }

    /**
     * Whether `config.audit` is there: it can ignore an advisory or a kind of them.
     */
    public function configuresAudit(): bool
    {
        return array_key_exists('audit', self::entry($this->manifest, 'config'));
    }

    /**
     * @return list<string> the PSR-4 and PSR-0 prefixes of the installed packages
     */
    public function installedPrefixes(): array
    {
        $packages = self::entry($this->installed, 'packages');
        $prefixes = array_merge(...array_map(self::prefixesOf(...), $packages));

        return array_values(array_unique(array_filter($prefixes, is_string(...))));
    }

    /**
     * @return list<array-key> the PSR-4 and PSR-0 prefixes of an installed package
     */
    private static function prefixesOf(mixed $package): array
    {
        $autoload = self::entry($package, 'autoload');

        return array_keys([...self::entry($autoload, 'psr-4'), ...self::entry($autoload, 'psr-0')]);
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
     * @return array<mixed> the entry of an array when both are arrays, or none
     */
    private static function entry(mixed $array, string $key): array
    {
        return self::arrayOf(self::arrayOf($array)[$key] ?? null);
    }

    /**
     * @return array<mixed> the value when it is an array, or none
     */
    private static function arrayOf(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * The path without its leading `./`, as a walk of the folder of the project writes it.
     */
    public static function fromRoot(string $file): string
    {
        return preg_replace('#^(?:\./)+#', '', $file) ?? $file;
    }
}
