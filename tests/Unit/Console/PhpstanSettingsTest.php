<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\PhpstanSettings;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\CannedRunner;
use Override;
use PHPUnit\Framework\TestCase;

final class PhpstanSettingsTest extends TestCase
{
    private const array REQUIRED = [
        'level' => 'max',
        'ignoreErrors' => [],
        'excludePaths' => ['analyseAndScan' => [], 'analyse' => []],
        'strictRulesInstalled' => true,
        'orbel' => ['modules' => []],
    ];

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-phpstan-' . bin2hex(random_bytes(4));
        Folders::create($this->project . '/tests', Folders::PRIVATE_FOLDER);
        $autoload = '"autoload": {"psr-4": {"App\\\\": ["src/", "lib"], "Lib\\\\": "lib/", "Bad\\\\": [1]}}';
        $autoloadDev = '"autoload-dev": {"psr-4": {"Fixtures\\\\": "fixtures/"}}';
        Files::write($this->project . '/composer.json', sprintf('{%s, %s}', $autoload, $autoloadDev));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testTheRequiredSettingsTurnNothingOff(): void
    {
        $paths = [7, $this->project . '/src', $this->project . '/lib', $this->project . '/tests'];

        self::assertSame([], $this->bypasses(['paths' => $paths] + self::REQUIRED));
    }

    public function testAnAnalysedFolderCoversTheFoldersUnderIt(): void
    {
        self::assertSame([], $this->bypasses(['paths' => [$this->project]] + self::REQUIRED));
    }

    public function testEachSettingBelowTheRequiredOnesIsABypass(): void
    {
        $parameters = [
            'level' => 8,
            'ignoreErrors' => ['#.#'],
            'excludePaths' => ['analyseAndScan' => [], 'analyse' => [$this->project . '/src/Generated']],
            'strictRulesInstalled' => false,
            'paths' => [$this->project . '/src', $this->project . '/li', $this->project . '/tests-other'],
        ];

        self::assertSame([
            'PHPStan settings: the level is under max',
            'PHPStan settings: errors are ignored (ignoreErrors or a baseline)',
            'PHPStan settings: paths are left out (excludePaths)',
            'PHPStan settings: phpstan/phpstan-strict-rules is not included',
            'PHPStan settings: the Orbel rules are not included (vendor/orbel/framework/extension.neon)',
            'PHPStan settings: lib/ is not analysed',
            'PHPStan settings: tests/ is not analysed',
        ], $this->bypasses($parameters));
    }

    public function testAMapOfModulesWithACycleIsRefused(): void
    {
        $modules = [
            'App\Billing' => ['App\Orders'],
            'App\Orders' => ['App\Users', 'App\Billing'],
            'App\Reports' => ['App\Orders'],
            'App\Users' => [],
        ];

        self::assertSame(
            ['PHPStan settings: orbel.modules has a cycle among App\Billing, App\Orders: remove one of these uses or '
                . 'merge modules'],
            $this->bypasses(['orbel' => ['modules' => $modules], 'paths' => [$this->project]] + self::REQUIRED),
        );
    }

    public function testSettingsThatCannotBeReadAreABypass(): void
    {
        $missing = new CannedRunner('Could not open input file: vendor/bin/phpstan');
        $settings = new PhpstanSettings($this->project, $missing);

        self::assertSame(
            ['PHPStan settings: they cannot be read. Could not open input file: vendor/bin/phpstan'],
            $settings->bypasses(),
        );
    }

    public function testAProjectWithoutFoldersOfCodeRequiresNone(): void
    {
        Folders::remove($this->project . '/tests');
        Files::write($this->project . '/composer.json', '{"autoload": {"files": ["bootstrap.php"]}}');
        $noPsr4 = $this->bypasses(self::REQUIRED);
        Files::write($this->project . '/composer.json', 'not json');

        self::assertSame([], $noPsr4);
        self::assertSame([], $this->bypasses(self::REQUIRED));
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<string>
     */
    private function bypasses(array $parameters): array
    {
        return new PhpstanSettings($this->project, CannedRunner::phpstan($parameters))->bypasses();
    }
}
