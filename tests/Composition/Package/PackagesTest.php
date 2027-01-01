<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package;

use LogicException;
use Orbel\Composition\Package\DeclaredFile;
use Orbel\Composition\Package\Packages;
use Orbel\Composition\Package\ProjectLines;
use Orbel\Config\Settings;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Tests\Composition\Package\Keyring\CountKeys;
use Orbel\Tests\Composition\Package\Keyring\KeyringPackage;
use Orbel\Tests\Composition\Package\Keyring\SignInWithKey;
use Orbel\Tests\NewProject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class PackagesTest extends TestCase
{
    private const string FILE = 'src/Shop/EntryPoints/Keyrings.php';

    public function testRefusesTwoFilesOfTheSamePackage(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('/a/Keyrings.php and /b/Keyrings.php hold the lines of the same package.');

        Packages::of([KeyringPackage::class], self::lines('/a/Keyrings.php', '/b/Keyrings.php'));
    }

    public function testReadsOnlyTheFileOfThePackage(): void
    {
        $packages = Packages::of([KeyringPackage::class], self::lines('/a/OtherKeyrings.php'));

        self::assertSame([], $packages->addRoutesTo([]));
    }

    public function testAsksForThePackageThatAToolNeeds(): void
    {
        $route = static fn(): Route => Route::get('/v1/keys', CountKeys::class)->tool('Counts the keys.');
        $project = new ProjectLines([], RouteCollector::in($route, 'The test')->routes, new Settings([]));

        $this->expectExceptionObject(new LogicException(
            '->tool() needs the package mcp, which is not installed. Run: orbel add mcp (U2).',
        ));

        Packages::of([KeyringPackage::class], $project);
    }

    public function testNamesTheFileWithoutALine(): void
    {
        $root = NewProject::with(self::FILE, '<?php');

        $this->expectExceptionObject(new LogicException("{$root}/" . self::FILE . ' opens no door.'));

        Packages::of([KeyringPackage::class], self::lines("{$root}/" . self::FILE));
    }

    public function testRefusesAnObjectThatIsAlreadyThere(): void
    {
        $file = self::projectWithTheLines() . '/' . self::FILE;
        $package = Packages::of([KeyringPackage::class], self::lines($file));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(SignInWithKey::class . ', which is already there (K8).');

        $package->objects(
            [SignInWithKey::class => new stdClass()],
            LentServices::to(null),
        );
    }

    private static function projectWithTheLines(): string
    {
        return NewProject::with(self::FILE, (string) file_get_contents(__DIR__ . '/Keyring/Keyrings.php'));
    }

    private static function lines(string ...$files): ProjectLines
    {
        $declared = array_map(static fn(string $file): DeclaredFile => new DeclaredFile($file), array_values($files));

        return new ProjectLines($declared, [], new Settings([]));
    }
}
