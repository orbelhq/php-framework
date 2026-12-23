<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * Finds the extensions that PHPStan would load by itself, those that `phpstan/extension-installer` lists: their
 * settings, services and bootstrap files run with the analysis, and no setting of `orbel check` can stop one from
 * ignoring an error, so the analysis does not run while there is one. The list is read by PHP with the autoloader of
 * the project.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class PhpstanExtensions
{
    private const string LIST = 'require "vendor/autoload.php";'
        . ' $config = "PHPStan\\\\ExtensionInstaller\\\\GeneratedConfig";'
        . ' echo json_encode(class_exists($config) ? array_keys($config::EXTENSIONS) : []);';

    public function __construct(private ProcessRunner $runner) {}

    /**
     * @return list<string> a line that names the extensions, or nothing when PHPStan loads none
     */
    public function refused(): array
    {
        $listed = $this->runner->capture([PHP_BINARY, '-r', self::LIST]);
        $names = json_decode($listed['output'], true);

        return match (true) {
            $names === [] => [],
            is_array($names) => ['PHPStan loads extensions, which the analysis of orbel check does not take: '
                . implode(', ', array_filter($names, is_string(...)))],
            default => ['The extensions of PHPStan cannot be read. ' . $listed['output']],
        };
    }
}
