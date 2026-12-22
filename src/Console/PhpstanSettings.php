<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;

/**
 * Reads the settings that PHPStan resolves, includes and local overrides counted, and finds those that turn a check
 * off: a level under max, an ignored error or a baseline, a path left out, missing strict or Orbel rules, a map of
 * modules with a cycle, or a folder of code (the PSR-4 folders of `autoload` in composer.json, and tests/) that is not
 * analysed.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class PhpstanSettings
{
    private const array COMMAND = [PHP_BINARY, 'vendor/bin/phpstan', 'dump-parameters', '--json'];

    /** The settings that `orbel check` requires. */
    private const array REQUIRED = [
        'level' => 'max',
        'ignoreErrors' => [],
        'excludePaths' => ['analyseAndScan' => [], 'analyse' => []],
        'strictRulesInstalled' => true,
    ];

    /** What is wrong when a setting differs from the required one. */
    private const array PROBLEMS = [
        'level' => 'the level is under max',
        'ignoreErrors' => 'errors are ignored (ignoreErrors or a baseline)',
        'excludePaths' => 'paths are left out (excludePaths)',
        'strictRulesInstalled' => 'phpstan/phpstan-strict-rules is not included',
    ];

    public function __construct(private string $basePath, private ProcessRunner $runner) {}

    /**
     * @return list<string> one line for each setting that turns a check of PHPStan off
     *
     * @throws FilesystemException when composer.json cannot be read
     */
    public function bypasses(): array
    {
        $parameters = $this->parameters();

        if (is_string($parameters)) {
            return [$parameters];
        }

        return [
            ...self::differences($parameters),
            ...self::orbelRules($parameters),
            ...self::moduleCycle($parameters),
            ...$this->unanalysed($parameters),
        ];
    }

    /**
     * @return array<mixed>|string the resolved settings, or why PHPStan cannot give them
     */
    private function parameters(): array|string
    {
        $dump = $this->runner->capture(self::COMMAND);
        $start = strpos($dump['output'], '{');
        $parameters = json_decode(substr($dump['output'], (int) $start), true);

        return is_array($parameters) ? $parameters : 'PHPStan settings: they cannot be read. ' . $dump['output'];
    }

    /**
     * @param array<mixed> $parameters
     *
     * @return list<string>
     */
    private static function differences(array $parameters): array
    {
        $differs = static fn(mixed $required, string $name): bool => ($parameters[$name] ?? null) !== $required;
        $wrong = array_keys(array_filter(self::REQUIRED, $differs, ARRAY_FILTER_USE_BOTH));

        return array_map(static fn(string $name): string => 'PHPStan settings: ' . self::PROBLEMS[$name], $wrong);
    }

    /**
     * @param array<mixed> $parameters
     *
     * @return list<string>
     */
    private static function orbelRules(array $parameters): array
    {
        $missing = 'PHPStan settings: the Orbel rules are not included (vendor/orbel/framework/extension.neon)';

        return array_key_exists('orbel', $parameters) ? [] : [$missing];
    }

    /**
     * @param array<mixed> $parameters
     *
     * @return list<string>
     */
    private static function moduleCycle(array $parameters): array
    {
        $orbel = (array) ($parameters['orbel'] ?? []);
        $cycle = self::cycle(array_filter((array) ($orbel['modules'] ?? []), is_array(...)));
        $message = 'PHPStan settings: orbel.modules has a cycle among %s: remove one of these uses or merge modules';

        return array_map(static fn(array $names): string => sprintf($message, implode(', ', $names)), $cycle);
    }

    /**
     * Removes the modules that use no remaining module, or that none uses, until all the others do both: a cycle.
     *
     * @param array<array<mixed>> $modules each module, with the modules it may use
     *
     * @return list<list<array-key>> the modules left, or nothing
     */
    private static function cycle(array $modules): array
    {
        $names = array_keys($modules);
        $used = array_merge(...array_values($modules));
        $using = static fn(array $uses): bool => array_any(
            $uses,
            static fn(mixed $module): bool => in_array($module, $names, true),
        );
        $isUsed = static fn(int|string $module): bool => in_array($module, $used, true);
        $left = array_filter(array_filter($modules, $using), $isUsed, ARRAY_FILTER_USE_KEY);

        return count($left) < count($modules) ? self::cycle($left) : array_values(array_filter([$names]));
    }

    /**
     * @param array<mixed> $parameters
     *
     * @return list<string> a line for each source folder of composer.json that PHPStan does not analyse
     */
    private function unanalysed(array $parameters): array
    {
        $paths = array_filter((array) ($parameters['paths'] ?? []), is_string(...));
        $analysed = fn(string $folder): bool => self::covers($paths, $this->basePath . '/' . $folder);
        $missing = array_filter($this->sourceFolders(), static fn(string $folder): bool => !$analysed($folder));

        $line = static fn(string $folder): string => sprintf('PHPStan settings: %s/ is not analysed', $folder);

        return array_values(array_map($line, $missing));
    }

    /**
     * @param array<string> $paths
     */
    private static function covers(array $paths, string $folder): bool
    {
        $covered = static fn(string $path): bool => $folder === $path || str_starts_with($folder, $path . '/');

        return array_any($paths, $covered);
    }

    /**
     * @return list<string> the PSR-4 folders of the code in composer.json and tests/, without their trailing slash
     *
     * @throws FilesystemException when composer.json cannot be read
     */
    private function sourceFolders(): array
    {
        $composer = json_decode(Files::contents($this->basePath . '/composer.json'), true);
        $autoload = is_array($composer) ? $composer['autoload'] ?? [] : [];
        $folders = [...self::psr4Folders($autoload), ...$this->testFolder()];
        $trimmed = array_map(static fn(string $folder): string => rtrim($folder, '/'), $folders);

        return array_values(array_unique($trimmed));
    }

    /**
     * @return list<string> tests, when the project has this folder
     */
    private function testFolder(): array
    {
        return is_dir($this->basePath . '/tests') ? ['tests'] : [];
    }

    /**
     * @return list<string>
     */
    private static function psr4Folders(mixed $autoload): array
    {
        $prefixes = is_array($autoload) ? $autoload['psr-4'] ?? [] : [];
        $asList = static fn(mixed $folder): array => (array) $folder;
        $folders = array_merge(...array_map($asList, array_values((array) $prefixes)));

        return array_values(array_filter($folders, is_string(...)));
    }
}
