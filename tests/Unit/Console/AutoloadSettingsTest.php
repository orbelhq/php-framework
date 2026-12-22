<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\AutoloadSettings;
use Orbel\Console\ComposerManifest;
use PHPUnit\Framework\TestCase;

final class AutoloadSettingsTest extends TestCase
{
    private const string TAKES = 'composer.json: %s loads "%s", which takes over the classes of %s: give it a '
        . 'namespace of its own';

    public function testOnePrefixOfPsr4FoldersInTheCodeIsRight(): void
    {
        $manifest = [
            'autoload' => ['psr-4' => ['App\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Tests\\' => ['tests/', 'server-tests']]],
            'config' => ['sort-packages' => true],
        ];

        self::assertSame([], self::bypasses($manifest));
    }

    public function testCodeLoadedOtherwiseThanByPsr4IsRefused(): void
    {
        $manifest = [
            'autoload' => ['psr-4' => ['App\\' => 'src/'], 'files' => ['helpers.php'], 'classmap' => ['lib/']],
            'autoload-dev' => ['psr-0' => ['Old_' => 'old/'], 'exclude-from-classmap' => ['src/Rule.php']],
        ];

        self::assertSame([
            'composer.json: autoload loads files, code that orbel check does not see: load PSR-4 folders only',
            'composer.json: autoload loads classmap, code that orbel check does not see: load PSR-4 folders only',
            'composer.json: autoload-dev loads psr-0, code that orbel check does not see: load PSR-4 folders only',
            'composer.json: autoload-dev loads exclude-from-classmap, code that orbel check does not see: load PSR-4 '
                . 'folders only',
        ], self::bypasses($manifest));
    }

    public function testTheCodeOfTheProjectHasOnePrefix(): void
    {
        $line = 'composer.json: autoload has %d PSR-4 prefixes: the code of the project has one, such as App\\';

        self::assertSame([sprintf($line, 0)], self::bypasses([]));
        self::assertSame(
            [sprintf($line, 2)],
            self::bypasses(['autoload' => ['psr-4' => ['App\\' => 'src/', 'Lib\\' => 'lib/']]]),
        );
    }

    public function testThePrefixOfTheCodeIsOneName(): void
    {
        self::assertSame(
            ['composer.json: autoload loads "Acme\\Shop\\": the prefix of the code is one name, such as App\\'],
            self::bypasses(['autoload' => ['psr-4' => ['Acme\\Shop\\' => 'src/']]]),
        );
    }

    public function testAFolderOutsideTheCodeOfTheProjectIsRefused(): void
    {
        $folders = [
            '/srv/app', '../shared', 'src/../vendor', 'vendor/acme',
            'vendor\\acme', 'Vendor/acme', 'storage', 'C:\\app',
        ];
        $line = 'composer.json: autoload loads App\\ from %s, outside the code of the project';

        self::assertSame(
            array_map(static fn(string $folder): string => sprintf($line, $folder), $folders),
            self::bypasses(['autoload' => ['psr-4' => ['App\\' => [...$folders, 'lib/', './src', '././app']]]]),
        );
    }

    public function testTheFoldersOutsideAreRefusedForEachPrefix(): void
    {
        $line = 'composer.json: autoload-dev loads %s from ../%s, outside the code of the project';

        self::assertSame(
            [sprintf($line, 'A\\', 'a'), sprintf($line, 'B\\', 'b')],
            self::bypasses(['autoload' => ['psr-4' => ['App\\' => 'src/']], 'autoload-dev' => ['psr-4' => [
                'A\\' => '../a',
                'B\\' => '../b',
            ]]]),
        );
    }

    public function testAPrefixThatTakesOverTheClassesOfAPackageIsRefused(): void
    {
        $manifest = [
            'autoload' => ['psr-4' => ['App\\' => 'src/']],
            'autoload-dev' => ['psr-4' => [
                'Orbel\\PHPStan\\' => 'shadow/',
                'PHPStan\\Rules\\' => 'rules/',
                'Orbelix\\' => 'x/',
            ]],
        ];
        $installed = ['packages' => [
            ['name' => 'orbel/framework', 'autoload' => ['psr-4' => ['Orbel\\' => 'src/']]],
            ['name' => 'phpunit/phpunit', 'autoload' => ['classmap' => ['src/']]],
            'broken',
        ]];

        self::assertSame([
            sprintf(self::TAKES, 'autoload-dev', 'Orbel\\PHPStan\\', 'Orbel\\'),
            sprintf(self::TAKES, 'autoload-dev', 'PHPStan\\Rules\\', 'PHPStan\\'),
        ], new AutoloadSettings(new ComposerManifest($manifest, $installed))->bypasses());
    }

    public function testAPrefixThatTakesOverAPsr0PackageAndTheEmptyPrefixAreRefused(): void
    {
        $manifest = [
            'autoload' => ['psr-4' => ['' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Twig_Extra\\' => 'twig/', 'App\\Fakes\\' => 'fakes/', 'Acme\\' => 'acme/']],
        ];
        $installed = ['packages' => [['autoload' => ['psr-0' => ['Twig_' => 'lib/', 'Acme\\Tool\\' => 'src/']]]]];

        self::assertSame([
            sprintf(self::TAKES, 'autoload', '', 'every package'),
            sprintf(self::TAKES, 'autoload-dev', 'Twig_Extra\\', 'Twig_'),
            sprintf(self::TAKES, 'autoload-dev', 'Acme\\', 'Acme\\Tool\\'),
        ], new AutoloadSettings(new ComposerManifest($manifest, $installed))->bypasses());
    }

    public function testAnAuditThatCanIgnoreAnAdvisoryIsRefused(): void
    {
        $audit = ['audit' => ['abandoned' => 'ignore']];
        $manifest = ['autoload' => ['psr-4' => ['App\\' => 'src/']], 'config' => $audit];

        self::assertSame(['composer.json: config.audit can ignore an advisory'], self::bypasses($manifest));
    }

    /**
     * @param array<mixed> $manifest
     *
     * @return list<string>
     */
    private static function bypasses(array $manifest): array
    {
        return new AutoloadSettings(new ComposerManifest($manifest))->bypasses();
    }
}
