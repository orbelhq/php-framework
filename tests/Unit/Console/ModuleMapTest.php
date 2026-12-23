<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ModuleMap;
use Orbel\Tests\Fixtures\CannedRunner;
use Orbel\Tests\Fixtures\CountingRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModuleMapTest extends TestCase
{
    public function testTheMapIsReadFromTheParametersThatPhpstanResolves(): void
    {
        $modules = ['App\Orders' => ['App\Users'], 'App\Users' => []];
        $runner = CannedRunner::phpstan(['level' => 'max', 'orbel' => ['modules' => $modules]]);

        self::assertSame($modules, new ModuleMap($runner)->read());
    }

    public function testThePureNamespacesAreReadBesideTheMap(): void
    {
        $orbel = ['modules' => [], 'pure' => [7, 'App\Orders\Domain']];

        self::assertSame(['App\Orders\Domain'], new ModuleMap(CannedRunner::phpstan(['orbel' => $orbel]))->pure());
        self::assertSame([], new ModuleMap(new CannedRunner('Could not open input file'))->pure());
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function wrongMaps(): iterable
    {
        yield 'a use that is not a name' => [['App\Orders' => [7, 'App\Users']]];

        yield 'a module that is not a name' => [[3 => ['App\Users']]];

        yield 'uses that are not a list' => [['App\Users' => 'App\Orders']];

        yield 'uses with keys' => [['App\Users' => ['orders' => 'App\Orders']]];
    }

    /**
     * @param array<mixed> $modules
     */
    #[DataProvider('wrongMaps')]
    public function testAMapOfAnotherShapeCannotBeRead(array $modules): void
    {
        $map = new ModuleMap(CannedRunner::phpstan(['orbel' => ['modules' => $modules]]));

        self::assertSame(
            'orbel.modules cannot be read. It names each module with the list of the modules it may use.',
            $map->read(),
        );
    }

    public function testParametersWithoutAMapCannotBeRead(): void
    {
        $map = new ModuleMap(CannedRunner::phpstan(['orbel' => []]));

        self::assertSame(
            'orbel.modules cannot be read. It names each module with the list of the modules it may use.',
            $map->read(),
        );
    }

    public function testParametersThatPhpstanCannotGiveCannotBeRead(): void
    {
        $map = new ModuleMap(new CannedRunner('Could not open input file: vendor/bin/phpstan'));

        self::assertSame('orbel.modules cannot be read. Could not open input file: vendor/bin/phpstan', $map->read());
    }

    public function testTheMapIsReadOnce(): void
    {
        $runner = new CountingRunner(CannedRunner::phpstan(['orbel' => ['modules' => ['App\\Users' => []]]]));
        $map = new ModuleMap($runner);

        self::assertSame($map->read(), $map->read());
        self::assertSame(1, $runner->captures);
    }
}
