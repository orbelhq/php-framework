<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;

/**
 * The tests of `orbel check`: every test of `tests/`, without the settings of the project, failing on any issue,
 * skipped or incomplete test, or on no test at all. A test that ends PHP early, with an `exit(0)`, leaves PHPUnit no
 * time to log its end, so the run passes only when the log of PHPUnit ends with its own success too. The log is
 * written by the process that runs the tests: code that forges it on purpose is left to the review.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class TestRun
{
    /** The last line of the log of PHPUnit after a run that passed. */
    public const string FINISHED = 'PHPUnit Finished (Shell Exit Code: 0)';

    public const string CUT_SHORT = 'The tests did not run to their end.';

    /** `--fail-on-all-issues` also fails on a skipped or incomplete test, on no test, and shows every issue. */
    private const array OPTIONS = [
        '--no-configuration', '--no-progress', '--do-not-cache-result', '--fail-on-all-issues',
    ];

    public function __construct(private ProcessRunner $runner) {}

    /**
     * @return array{exit_code: int, output: string}
     *
     * @throws FilesystemException when the folder of the log cannot be created, read or removed
     */
    public function run(): array
    {
        $folder = sys_get_temp_dir() . '/orbel-check-' . bin2hex(random_bytes(8));
        Folders::create($folder, Folders::PRIVATE_FOLDER);

        try {
            return self::checked($this->runner->capture(self::command($folder . '/phpunit.log')), $folder);
        } finally {
            Folders::remove($folder);
        }
    }

    /**
     * @return list<string>
     */
    private static function command(string $log): array
    {
        $php = [PHP_BINARY, '-d', 'memory_limit=1G', 'vendor/bin/phpunit'];

        return [...$php, ...self::OPTIONS, '--log-events-text', $log, 'tests'];
    }

    /**
     * @param array{exit_code: int, output: string} $result
     *
     * @return array{exit_code: int, output: string}
     */
    private static function checked(array $result, string $folder): array
    {
        return $result['exit_code'] !== 0 || self::finished($folder . '/phpunit.log')
            ? $result
            : ['exit_code' => 1, 'output' => trim($result['output'] . "\n" . self::CUT_SHORT)];
    }

    /**
     * @throws FilesystemException when the log exists and cannot be read
     */
    private static function finished(string $log): bool
    {
        return str_ends_with(rtrim(Files::read($log) ?? ''), "\n" . self::FINISHED);
    }
}
