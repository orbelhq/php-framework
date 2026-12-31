<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package;

use LogicException;
use Orbel\Composition\Package\InstalledPackages;
use Orbel\Tests\Composition\Package\Keyring\KeyringPackage;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Composer remembers what it found, so each test has its own process. */
#[RunTestsInSeparateProcesses]
final class InstalledPackagesTest extends TestCase
{
    public function testFindsNoneInANewProject(): void
    {
        self::assertSame([], InstalledPackages::classes());
    }

    public function testFindsThePackageThatComposerInstalled(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');

        self::assertSame([KeyringPackage::class], InstalledPackages::classes());
    }

    public function testCountsOnceAPackageThatTwoAutoloadersKnow(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');

        self::assertCount(1, InstalledPackages::classes());
    }

    public function testIgnoresAPackageThatIsNotOfOrbel(): void
    {
        InstalledPackage::in('stranger/keyring', __DIR__ . '/Keyring');

        self::assertSame([], InstalledPackages::classes());
    }

    #[TestWith(['{"extra": {"orbel": "Shop\\\\Nowhere"}}'], 'a class that does not exist')]
    #[TestWith(['{"extra": {"orbel": "stdClass"}}'], 'a class of something else')]
    #[TestWith(['{"extra": {}}'], 'no class')]
    #[TestWith(['{}'], 'nothing')]
    #[TestWith(['{'], 'not JSON')]
    public function testRefusesAPackageThatDoesNotNameItsClass(string $manifest): void
    {
        $folder = sys_get_temp_dir() . '/package-' . bin2hex(random_bytes(6));
        mkdir($folder);
        file_put_contents("{$folder}/composer.json", $manifest);
        InstalledPackage::in('orbel/broken', $folder);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The package orbel/broken does not name the class that starts it.');

        InstalledPackages::classes();
    }
}
