<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ComposerManifest;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

final class ComposerManifestTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-composer-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/vendor/composer', 0o777, true);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testTheManifestAndTheInstalledPackagesAreReadFromTheProject(): void
    {
        file_put_contents($this->project . '/composer.json', '{"autoload": {"psr-4": {"App\\\\": "src/"}}}');
        $installed = '{"packages": [{"autoload": {"psr-4": {"Acme\\\\": "src/"}}}]}';
        file_put_contents($this->project . '/vendor/composer/installed.json', $installed);
        $composer = ComposerManifest::withPackages($this->project);

        self::assertSame(['App\\' => ['src/']], $composer->sourceFolders('autoload'));
        self::assertSame(['Acme\\'], $composer->installedPrefixes());
        self::assertSame([], ComposerManifest::of($this->project)->installedPrefixes());
    }

    public function testTheKindsOfASectionAreItsNamedKeys(): void
    {
        $composer = new ComposerManifest(['autoload' => ['src/', 'files' => ['a.php']]]);

        self::assertSame(['files'], $composer->autoloadKinds('autoload'));
        self::assertSame([], $composer->autoloadKinds('autoload-dev'));
    }

    public function testThePrefixesKeepTheirFoldersThatAreText(): void
    {
        $composer = new ComposerManifest(['autoload' => ['psr-4' => ['lib/', 'App\\' => ['src/', 3, 'lib/']]]]);

        self::assertSame(['App\\' => ['src/', 'lib/']], $composer->sourceFolders('autoload'));
    }

    public function testThePrefixesOfThePackagesAreListedOnce(): void
    {
        $prefixes = static fn(array $psr4): array => ['autoload' => ['psr-4' => $psr4]];
        $installed = ['packages' => [
            $prefixes(['src/']),
            $prefixes(['Acme\\' => 'src/']),
            $prefixes(['Acme\\' => 'lib/', 'Beta\\' => 'src/']),
        ]];

        self::assertSame(['Acme\\', 'Beta\\'], new ComposerManifest([], $installed)->installedPrefixes());
    }
}
