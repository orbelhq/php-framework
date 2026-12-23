<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use PHPUnit\Framework\TestCase;

/**
 * The modules of `src/` are flat, and the tests, the map and the documentation name the same ones. The map lists what
 * each one uses, and nothing that it could use: `ModuleDependencyRule` refuses only a use that is missing there.
 */
final class LayoutTest extends TestCase
{
    public function testEachModuleHasItsUnitTests(): void
    {
        self::assertSame(self::folders('src'), self::folders('tests/Unit'));
    }

    public function testEachModuleIsInTheMapAndInTheArchitecture(): void
    {
        $map = Files::contents(self::root() . '/phpstan.neon.dist');
        $table = Files::contents(self::root() . '/ARCHITECTURE.md');

        foreach (self::folders('src') as $module) {
            self::assertStringContainsString("\n            Orbel\\{$module}: [", $map);
            self::assertMatchesRegularExpression('/^\| [^|]*`' . $module . '`/m', $table);
        }
    }

    public function testTheMapListsOnlyTheModulesThatEachOneUses(): void
    {
        $map = Files::contents(self::root() . '/phpstan.neon.dist');

        foreach (self::folders('src') as $module) {
            self::assertStringContainsString(
                sprintf("\n            Orbel\\%s: [%s]\n", $module, implode(', ', self::usedBy($module))),
                $map,
            );
        }
    }

    /**
     * The modules that the code of a module imports, sorted.
     *
     * @return list<string>
     */
    private static function usedBy(string $module): array
    {
        $folder = self::root() . '/src/' . $module . '/';
        $files = array_filter(Folders::files($folder), static fn(string $file): bool => str_ends_with($file, '.php'));
        $read = static fn(string $file): string => Files::contents($folder . $file);
        $code = implode("\n", array_map($read, $files));
        preg_match_all('/^use (?:function |const )?(Orbel\\\\\w+)\\\\/m', $code, $imports);
        $used = array_diff(array_unique($imports[1]), ['Orbel\\' . $module]);
        sort($used);

        return $used;
    }

    /**
     * @return array<int, string>
     */
    private static function folders(string $path): array
    {
        return array_map(
            basename(...),
            array_filter((array) glob(self::root() . '/' . $path . '/*', GLOB_ONLYDIR), is_string(...)),
        );
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
