<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package;

use LogicException;
use Orbel\Composition\Package\DeclaredFile;
use Orbel\Composition\Package\Packages;
use Orbel\Composition\Package\ProjectLines;
use Orbel\Config\Settings;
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
