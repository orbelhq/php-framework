<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;

/**
 * The tools of `orbel check`, each with the settings of the core: the style of `php-cs-fixer.php`, PHPStan with
 * {@see PhpstanConfig} and the tests of {@see TestRun}. Their files live in a private folder, removed at the end.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class CheckTools
{
    public function __construct(private ProcessRunner $runner, private PhpstanConfig $config) {}

    /**
     * @return list<array{name: string, passed: bool, exit_code: int, output: string}>
     *
     * @throws FilesystemException when the private folder or its files cannot be written, read or removed
     */
    public function run(): array
    {
        $folder = sys_get_temp_dir() . '/orbel-check-' . bin2hex(random_bytes(8));
        Folders::create($folder, Folders::PRIVATE_FOLDER);

        try {
            return [
                self::step('style', $this->runner->capture(self::style())),
                self::step('analyse', $this->analyse($folder)),
                self::step('tests', new TestRun($this->runner)->run($folder)),
            ];
        } finally {
            Folders::remove($folder);
        }
    }

    /**
     * @return list<string>
     */
    private static function style(): array
    {
        $config = '--config=' . dirname(__DIR__, 2) . '/php-cs-fixer.php';
        $options = ['--using-cache=no', '--diff', '--show-progress=none'];

        return [PHP_BINARY, 'vendor/bin/php-cs-fixer', 'check', $config, ...$options];
    }

    /**
     * The analysis, unless PHPStan would load an extension.
     *
     * @return array{exit_code: int, output: string}
     *
     * @throws FilesystemException when the settings cannot be written
     */
    private function analyse(string $folder): array
    {
        $refused = new PhpstanExtensions($this->runner)->refused();

        if ($refused !== []) {
            return ['exit_code' => 1, 'output' => implode("\n", $refused)];
        }

        $settings = $folder . '/phpstan.neon';
        Files::write($settings, $this->config->json($folder . '/phpstan'));
        $command = ['analyse', '--configuration=' . $settings, '--no-progress', '--memory-limit=1G'];

        return $this->runner->capture([PHP_BINARY, 'vendor/bin/phpstan', ...$command]);
    }

    /**
     * @param array{exit_code: int, output: string} $result
     *
     * @return array{name: string, passed: bool, exit_code: int, output: string}
     */
    private static function step(string $name, array $result): array
    {
        return ['name' => $name, 'passed' => $result['exit_code'] === 0] + $result;
    }
}
