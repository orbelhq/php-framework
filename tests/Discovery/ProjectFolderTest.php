<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery;

use Double\Labels\Application\LabelPrinter as Double;
use LogicException;
use Missing\Labels\Application\LabelPrinter as Missing;
use Orbel\Discovery\ProjectFolder;
use Orbel\Routing\Route;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Witness\Parcels\Application\ParcelQueries;
use Witness\Parcels\Domain\ParcelCounts;
use Witness\Parcels\Infrastructure\Counting\SqlParcelCounts;
use Witness\Parcels\Infrastructure\SqlParcelQueries;

final class ProjectFolderTest extends TestCase
{
    public function testReadsTheRoutesOfEachDomain(): void
    {
        $paths = array_map(
            static fn(Route $route): string => $route->path,
            new ProjectFolder(__DIR__ . '/../Witness')->routes(),
        );

        self::assertContains('/v1/countries/{countryCode}', $paths);
        self::assertContains('/v1/visits', $paths, 'In a folder of its layer');
    }

    public function testStartsWithoutAnyDomain(): void
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir("{$root}/src", recursive: true);

        self::assertSame([], new ProjectFolder($root)->routes());
    }

    public function testReadsTheFilesOfRoutesInTheSameOrderAndNoOther(): void
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        $files = ['Late/OrderRoutes.php', 'BookRoutes.php', '._BookRoutes.php', '.history/BookRoutes.php', 'Notes.php'];

        foreach ($files as $position => $file) {
            $path = "{$root}/src/Shop/EntryPoints/{$file}";
            is_dir(dirname($path)) || mkdir(dirname($path), recursive: true);
            $route = "Orbel\\Routing\\Route::get('/v1/{$position}', %s::class, 'countTwice')->public();";
            file_put_contents($path, '<?php ' . sprintf($route, ParcelQueries::class));
        }

        $routes = new ProjectFolder($root)->routes();

        self::assertSame(['/v1/1', '/v1/0'], array_map(static fn(Route $route): string => $route->path, $routes));
    }

    public function testRunsNoFileOfTheInfrastructureThatIsNotAClass(): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../Witness'));

        ob_start();
        $project->implementation(ParcelQueries::class);

        self::assertSame('', ob_get_clean());
    }

    public function testFindsTheClassThatDoesWhatAnInterfaceSays(): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../Witness'));

        self::assertSame(SqlParcelQueries::class, $project->implementation(ParcelQueries::class));
    }

    public function testFindsItInAFolderOfTheInfrastructure(): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../Witness'));

        self::assertSame(SqlParcelCounts::class, $project->implementation(ParcelCounts::class));
    }

    /** @param class-string $contract */
    #[TestWith(['missing', Missing::class, 'No class of src/Labels/Infrastructure implements'], 'none')]
    #[TestWith(['double', Double::class, 'ScreenPrinter implement'], 'two')]
    #[TestWith(['double', Missing::class, 'so the kernel does not know which class to build'], 'another project')]
    public function testRefusesAnInterfaceWithoutOneClass(string $fault, string $contract, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        new ProjectFolder((string) realpath(__DIR__ . "/../Witness/faults/{$fault}"))->implementation($contract);
    }

    public function testRefusesAFolderThatIsNotAProject(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(L23)');

        new ProjectFolder(__DIR__)->routes();
    }
}
