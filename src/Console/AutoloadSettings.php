<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * Finds what the autoloader of a project would hide from `orbel check`: every tool loads it, so `composer.json` loads
 * PSR-4 folders only, inside the code of the project, with one prefix for the code (`autoload`), none of which takes
 * over the classes of a package; and `composer audit` reads every advisory.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class AutoloadSettings
{
    /** The namespace of PHPStan, whose classes its archive loads after the autoloader of the project. */
    private const string PHPSTAN = 'PHPStan\\';

    public function __construct(private ComposerManifest $composer) {}

    /**
     * Whether a PSR-4 folder is in the code of the project: relative, without `.` or `..` but a leading `./`, and not
     * in a folder of the root that holds no code of its own, whatever the case of its name.
     */
    public static function isInCode(string $folder): bool
    {
        $path = ComposerManifest::fromRoot($folder);
        $root = strtolower(explode('/', strtr($path, '\\', '/'))[0]);

        return preg_match('#^[/\\\\]|^[A-Za-z]:|(?:^|[/\\\\])\.\.?(?:[/\\\\]|$)#', $path) !== 1
            && !in_array($root, ProjectCode::OUTSIDE, true);
    }

    /**
     * @return list<string> one line for each setting of the autoloader that is refused
     */
    public function bypasses(): array
    {
        $kinds = array_merge(...array_map($this->otherKinds(...), ComposerManifest::SECTIONS));
        $folders = array_merge(...array_map($this->foldersOutside(...), ComposerManifest::SECTIONS));
        $audit = $this->composer->configuresAudit() ? ['composer.json: config.audit can ignore an advisory'] : [];

        return [...$kinds, ...$this->codePrefix(), ...$folders, ...$this->takeOvers(), ...$audit];
    }

    /**
     * @return array<int, string>
     */
    private function otherKinds(string $section): array
    {
        $others = array_diff($this->composer->autoloadKinds($section), ['psr-4']);
        $line = static fn(string $kind): string => sprintf(
            'composer.json: %s loads %s, code that orbel check does not see: load PSR-4 folders only',
            $section,
            $kind,
        );

        return array_map($line, $others);
    }

    /**
     * The prefix of the code: one, of one name, such as `App\`, which the map of the modules is under.
     *
     * @return array<int, string>
     */
    private function codePrefix(): array
    {
        $prefixes = array_keys($this->composer->sourceFolders('autoload'));
        $count = 'composer.json: autoload has %d PSR-4 prefixes: the code of the project has one, such as App\\';
        $long = 'composer.json: autoload loads "%s": the prefix of the code is one name, such as App\\';
        $isLong = static fn(string $prefix): bool => $prefix !== '' && preg_match('/^\w+\\\\$/', $prefix) !== 1;
        $line = static fn(string $prefix): string => sprintf($long, $prefix);

        return count($prefixes) === 1
            ? array_map($line, array_filter($prefixes, $isLong))
            : [sprintf($count, count($prefixes))];
    }

    /**
     * @return list<string>
     */
    private function foldersOutside(string $section): array
    {
        $outside = [];

        foreach ($this->composer->sourceFolders($section) as $prefix => $folders) {
            $refused = array_filter($folders, static fn(string $folder): bool => !self::isInCode($folder));
            $line = static fn(string $folder): string => sprintf(
                'composer.json: %s loads %s from %s, outside the code of the project',
                $section,
                $prefix,
                $folder,
            );
            $outside[] = array_map($line, $refused);
        }

        return array_merge(...$outside);
    }

    /**
     * The prefixes that take over the classes of the packages or of PHPStan, which the tools load.
     *
     * @return list<string>
     */
    private function takeOvers(): array
    {
        $taken = [...$this->composer->installedPrefixes(), self::PHPSTAN];

        $takenIn = fn(string $section): array => $this->takenIn($section, $taken);

        return array_merge(...array_map($takenIn, ComposerManifest::SECTIONS));
    }

    /**
     * @param list<string> $taken the prefixes whose classes the section may not take over: nor a prefix under them,
     *     nor one over them, which Composer tries before a PSR-0 prefix
     *
     * @return array<int, string>
     */
    private function takenIn(string $section, array $taken): array
    {
        $takes = static fn(string $prefix): ?string => $prefix === '' ? 'every package' : array_find(
            $taken,
            static fn(string $taken): bool => str_starts_with($prefix, $taken) || str_starts_with($taken, $prefix),
        );
        $line = static fn(string $prefix): string => sprintf(
            'composer.json: %s loads "%s", which takes over the classes of %s: give it a namespace of its own',
            $section,
            $prefix,
            $takes($prefix),
        );
        $prefixes = array_keys($this->composer->sourceFolders($section));

        return array_map($line, array_filter($prefixes, static fn(string $prefix): bool => $takes($prefix) !== null));
    }
}
