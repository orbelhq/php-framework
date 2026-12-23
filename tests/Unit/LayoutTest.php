<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit;

use Orbel\Filesystem\Files;
use PHPUnit\Framework\TestCase;

/**
 * The modules of `src/` are flat, and the tests, the map and the documentation name the same ones.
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
