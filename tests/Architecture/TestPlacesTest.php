<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class TestPlacesTest extends TestCase
{
    private const string TESTS = __DIR__ . '/../';

    private const string CLASSES = __DIR__ . '/../../src/';

    public function testEachTestHasTheFolderAndTheNameOfItsClass(): void
    {
        foreach (self::classes() as $class) {
            self::assertFileExists(self::CLASSES . $class);
        }
    }

    /** @return list<string> the class that each test names, such as `Decimal/Decimal.php` */
    private static function classes(): array
    {
        $folder = new RecursiveDirectoryIterator(self::TESTS, FilesystemIterator::SKIP_DOTS);
        $classes = [];

        foreach (new RecursiveIteratorIterator($folder) as $file) {
            $path = $file instanceof SplFileInfo ? substr($file->getPathname(), strlen(self::TESTS)) : '';

            if (str_ends_with($path, 'Test.php') && !str_starts_with($path, 'Architecture/')) {
                $classes[] = substr($path, 0, -strlen('Test.php')) . '.php';
            }
        }

        return $classes;
    }
}
