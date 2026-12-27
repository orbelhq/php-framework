<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Bypasses;
use Orbel\Console\ModuleMap;
use Orbel\Console\ProjectCode;
use Orbel\Console\ProjectSettings;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\CannedRunner;
use Orbel\Tests\Fixtures\ListedStream;
use Override;
use PHPUnit\Framework\TestCase;

final class BypassesTest extends TestCase
{
    /** A map of modules that PHPStan resolves, with no cycle. */
    private const array MAP = ['orbel' => ['modules' => ['App\\Users' => []]]];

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

    public function testCodeOutOfTheFoldersOfTheProjectIsABypass(): void
    {
        $this->write('bootstrap/app.php', "<?php\n");
        $this->write('config/api.php', "<?php\n");

        self::assertSame(['config/api.php is out of the folders of a project: src/ holds the domains, bootstrap/ what '
            . 'they share, with its middleware/, then database/, public/ and tests/'], $this->bypasses());
    }

    public function testTheFormerNameOfALayerIsABypass(): void
    {
        $this->write('bootstrap/app.php', "<?php\n");
        $this->write('src/Orders/Http/OrderRoutes.php', "<?php\n");

        self::assertSame(['src/Orders/Http is the layer Interfaces of its domain: rename the folder to Interfaces/, or '
            . 'the rules of the layers do not read it'], $this->bypasses());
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
        $this->write('psalm-taint.xml', "<psalm>\n<issueHandlers><TaintedSql/></issueHandlers>\n</psalm>\n");
        $this->write('composer.json', '{"config": {"audit": {"ignore": ["PKSA-1"]}}}');

        self::assertSame([
            'phpunit.xml.dist:2 a path left out of the tests or the coverage',
            'infection.json5:2 an ignored mutant',
            'psalm-taint.xml:2 an ignored issue or file',
            'composer.json:1 an ignored security advisory',
        ], $this->bypasses());
    }

    public function testATurnedOffMutatorIsABypass(): void
    {
        $this->write('infection.json5', "{\n    mutators: {'@default': true,\n        TrueValue: false}\n}\n");

        self::assertSame(['infection.json5:3 a mutator turned off'], $this->bypasses());
    }

    public function testTheSettingsOfTheStyleThatTheCoreSetsAreNotRead(): void
    {
        $this->write('.php-cs-fixer.dist.php', "<?php\n\n\$finder->exclude('generated');\n");

        self::assertSame([], $this->bypasses());
    }

    public function testAWrongMapOfModulesIsABypass(): void
    {
        $code = new ProjectCode($this->project);
        $settings = new ProjectSettings(new ModuleMap(new CannedRunner('Could not open input file')), $code);
        $bypasses = new Bypasses($code, $settings);

        $unread = 'PHPStan settings: orbel.modules cannot be read. Could not open input file';
        self::assertSame([$unread], $bypasses->find());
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

    public function testAFileWhoseNameTheToolsCannotBeGivenIsABypass(): void
    {
        $this->write('src/Back\\Slash.php', "<?php\n");

        self::assertSame([
            'src/Back\\Slash.php a name that is not UTF-8 or holds a backslash, which the tools cannot be given',
        ], $this->bypasses());
    }

    public function testAFileWhoseNameIsNotUtf8IsABypass(): void
    {
        ListedStream::register("Caf\xE9.php");

        try {
            $bypasses = self::bypassesOf(ListedStream::PROTOCOL . '://project');
        } finally {
            ListedStream::unregister();
        }

        self::assertSame([
            'src/Caf?.php a name that is not UTF-8 or holds a backslash, which the tools cannot be given',
        ], $bypasses);
    }

    public function testAProjectThatCannotBeListedFails(): void
    {
        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage('Cannot list "' . $this->project . '/missing"');

        $this->bypasses('/missing');
    }

    /**
     * @return list<string>
     */
    private function bypasses(string $folder = ''): array
    {
        return self::bypassesOf($this->project . $folder);
    }

    /**
     * @return list<string>
     */
    private static function bypassesOf(string $project): array
    {
        $code = new ProjectCode($project);
        $modules = new ModuleMap(CannedRunner::phpstan(self::MAP));

        return new Bypasses($code, new ProjectSettings($modules, $code))->find();
    }

    private function write(string $file, string $contents): void
    {
        Folders::create(dirname($this->project . '/' . $file), Folders::PRIVATE_FOLDER);
        Files::write($this->project . '/' . $file, $contents);
    }
}
