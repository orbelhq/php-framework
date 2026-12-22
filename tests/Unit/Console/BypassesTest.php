<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Bypasses;
use Orbel\Console\PhpstanSettings;
use Orbel\Console\ProjectCode;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\CannedRunner;
use Override;
use PHPUnit\Framework\TestCase;

final class BypassesTest extends TestCase
{
    private const array REQUIRED = [
        'level' => 'max',
        'ignoreErrors' => [],
        'excludePaths' => ['analyseAndScan' => [], 'analyse' => []],
        'strictRulesInstalled' => true,
        'orbel' => [],
    ];

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-bypasses-' . bin2hex(random_bytes(4));
        Folders::create($this->project, Folders::PRIVATE_FOLDER);
        $this->write('composer.json', '{"autoload": {"psr-4": {"App\\\\": "src/"}}}');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testACleanProjectHasNoBypass(): void
    {
        $this->write('src/Clean.php', "<?php\n// A comment.\n\$text = '@phpstan-ignore markTestSkipped';\n");
        $this->write('README.md', "Never write @phpstan-ignore.\n");

        self::assertSame([], $this->bypasses());
    }

    public function testACommentThatSilencesAToolIsABypass(): void
    {
        $this->write('src/Silenced.php', implode("\n", [
            '<?php',
            '$a = 1; // @phpstan-ignore variable.undefined',
            '// phpcs:ignore',
            '/** @codeCoverageIgnore */',
            '/** @infection-ignore-all */',
            '/** @psalm-suppress MixedAssignment */',
            '// @php-cs-fixer-ignore',
        ]));

        self::assertSame([
            'src/Silenced.php:2 @phpstan-ignore',
            'src/Silenced.php:3 phpcs:',
            'src/Silenced.php:4 @codeCoverageIgnore',
            'src/Silenced.php:5 @infection-ignore',
            'src/Silenced.php:6 @psalm-suppress',
            'src/Silenced.php:7 @php-cs-fixer-ignore',
        ], $this->bypasses());
    }

    public function testASkippedTestOrCodeHiddenFromTheCoverageIsABypass(): void
    {
        $this->write('tests/SkippedTest.php', implode("\n", [
            '<?php',
            'self::markTestSkipped("later");',
            '$this->markTestIncomplete();',
            '#[\PHPUnit\Framework\Attributes\CodeCoverageIgnore]',
            'function markTestSkippedLater(): void {}',
            '#[CoversNothing]',
        ]));

        self::assertSame([
            'tests/SkippedTest.php:2 markTestSkipped',
            'tests/SkippedTest.php:3 markTestIncomplete',
            'tests/SkippedTest.php:4 CodeCoverageIgnore',
            'tests/SkippedTest.php:6 CoversNothing',
        ], $this->bypasses());
    }

    public function testATestThatRunsUnderAConditionOrAssertsNothingIsABypass(): void
    {
        $this->write('tests/ConditionalTest.php', implode("\n", [
            '<?php',
            "#[RequiresPhpExtension('pdo_mysql'), RequiresOperatingSystemFamily('Linux')]",
            '#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]',
            '$this->expectNotToPerformAssertions();',
            '/** @requires extension pdo_mysql */',
            '/** @doesNotPerformAssertions @coversNothing */',
            'function testThatRequiresASession(): void {}',
        ]));

        self::assertSame([
            'tests/ConditionalTest.php:2 RequiresPhpExtension',
            'tests/ConditionalTest.php:2 RequiresOperatingSystemFamily',
            'tests/ConditionalTest.php:3 DoesNotPerformAssertions',
            'tests/ConditionalTest.php:4 expectNotToPerformAssertions',
            'tests/ConditionalTest.php:5 @requires',
            'tests/ConditionalTest.php:6 @coversNothing',
        ], $this->bypasses());
    }

    public function testATestThatCountsAnAssertionOrHidesAnIssueIsABypass(): void
    {
        $this->write('tests/QuietTest.php', implode("\n", [
            '<?php',
            '$this->addToAssertionCount(1);',
            '$this->addtoassertioncount(1);',
            '#[IgnoreDeprecations, \\PHPUnit\\Framework\\Attributes\\IgnorePhpunitDeprecations]',
            '#[WithoutErrorHandler]',
            'function addToAssertionCountLater(): void {}',
        ]));

        self::assertSame([
            'tests/QuietTest.php:2 addToAssertionCount',
            'tests/QuietTest.php:3 addtoassertioncount',
            'tests/QuietTest.php:4 IgnoreDeprecations',
            'tests/QuietTest.php:4 IgnorePhpunitDeprecations',
            'tests/QuietTest.php:5 WithoutErrorHandler',
        ], $this->bypasses());
    }

    public function testASettingThatHidesCodeFromAToolIsABypass(): void
    {
        $this->write('phpunit.xml.dist', "\n<source><exclude><directory>src</directory></exclude></source>\n");
        $this->write('infection.json5', "{\n    mutators: {'@default': true, global-ignoreSourceCodeByRegex: []}\n}\n");
        $this->write('.php-cs-fixer.php', "<?php\n\$finder->in('src')->notPath('Generated');\n");
        $this->write('psalm-taint.xml', "<psalm>\n<issueHandlers><TaintedSql/></issueHandlers>\n</psalm>\n");
        $this->write('composer.json', '{"config": {"audit": {"ignore": ["PKSA-1"]}}}');

        self::assertSame([
            'phpunit.xml.dist:2 a path left out of the tests or the coverage',
            'infection.json5:2 an ignored mutant',
            '.php-cs-fixer.php:2 a path left out of the style',
            'psalm-taint.xml:2 an ignored issue or file',
            'composer.json:1 an ignored security advisory',
        ], $this->bypasses());
    }

    public function testATurnedOffMutatorAndAPathLeftOutOfTheStyleAreBypasses(): void
    {
        $this->write('infection.json5', "{\n    mutators: {'@default': true,\n        TrueValue: false}\n}\n");
        $this->write('.php-cs-fixer.dist.php', "<?php\n\n\$finder->exclude('generated');\n");

        self::assertSame([
            'infection.json5:3 a mutator turned off',
            '.php-cs-fixer.dist.php:3 a path left out of the style',
        ], $this->bypasses());
    }

    public function testPhpstanSettingsBelowTheRequiredOnesAreBypasses(): void
    {
        $settings = new PhpstanSettings($this->project, CannedRunner::phpstan(['level' => 5] + self::REQUIRED));
        $bypasses = new Bypasses(new ProjectCode($this->project), $settings);

        self::assertSame(
            ['PHPStan settings: the level is under max', 'PHPStan settings: src/ is not analysed'],
            $bypasses->find(),
        );
    }

    public function testAFileThatIsNeitherCodeNorSettingsIsNotRead(): void
    {
        $this->write('.env', 'APP_KEY=secret');
        chmod($this->project . '/.env', 0o000);

        self::assertSame([], $this->bypasses());
    }

    public function testTheFoldersOutsideTheCodeAreNotRead(): void
    {
        foreach (['vendor', 'storage', 'node_modules', '.git'] as $folder) {
            $this->write($folder . '/Skipped.php', "<?php\n// @phpstan-ignore-line\n");
        }

        self::assertSame([], $this->bypasses());
    }

    public function testTheCodeOfAnyOtherFolderIsRead(): void
    {
        foreach (['build', 'src/.hidden', 'src/vendor', 'lib'] as $folder) {
            $this->write($folder . '/Read.php', "<?php\n// @phpstan-ignore-line\n");
        }

        self::assertSame([
            'build/Read.php:2 @phpstan-ignore',
            'lib/Read.php:2 @phpstan-ignore',
            'src/.hidden/Read.php:2 @phpstan-ignore',
            'src/vendor/Read.php:2 @phpstan-ignore',
        ], $this->bypasses());
    }

    public function testACommandOfTheProjectIsReadAsCode(): void
    {
        $this->write('composer.json', '{"bin": ["orbel", "missing", 3]}');
        $this->write('orbel', "#!/usr/bin/env php\n<?php\n// @phpstan-ignore-line\n");

        self::assertSame(['orbel:3 @phpstan-ignore'], $this->bypasses());
    }

    public function testALinkToAFolderIsABypass(): void
    {
        $this->write('storage/legacy/Leak.php', "<?php\n// @phpstan-ignore-line\n");
        $this->write('src/Users/User.php', "<?php\n");
        symlink($this->project . '/storage/legacy', $this->project . '/src/Users/Legacy');

        $link = 'src/Users/Legacy a link to a folder, which hides its files from the check';
        self::assertSame([$link], $this->bypasses());
    }

    public function testASettingsFileThatIsCodeIsReadForBoth(): void
    {
        $this->write('.php-cs-fixer.php', "<?php\n\n\$finder->notPath('generated'); // @phpstan-ignore-line\n");

        self::assertSame([
            '.php-cs-fixer.php:3 @phpstan-ignore',
            '.php-cs-fixer.php:3 a path left out of the style',
        ], $this->bypasses());
    }

    public function testAProjectThatCannotBeListedFails(): void
    {
        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage('Cannot list "' . $this->project . '/missing"');

        $missing = $this->project . '/missing';

        $settings = new PhpstanSettings($missing, CannedRunner::phpstan(self::REQUIRED));
        new Bypasses(new ProjectCode($missing), $settings)->find();
    }

    /**
     * @return list<string>
     */
    private function bypasses(): array
    {
        $paths = ['paths' => [$this->project . '/src', $this->project . '/tests']];
        $settings = new PhpstanSettings($this->project, CannedRunner::phpstan($paths + self::REQUIRED));

        return new Bypasses(new ProjectCode($this->project), $settings)->find();
    }

    private function write(string $file, string $contents): void
    {
        Folders::create(dirname($this->project . '/' . $file), Folders::PRIVATE_FOLDER);
        Files::write($this->project . '/' . $file, $contents);
    }
}
