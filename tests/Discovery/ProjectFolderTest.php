<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery;

use Accounts\Notes\Application\WriteNote;
use Double\Labels\Application\LabelPrinter as Double;
use LogicException;
use Missing\Labels\Application\LabelPrinter as Missing;
use Orbel\Discovery\ProjectFolder;
use Orbel\Routing\Route;
use Orbel\Tests\NewProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RequestOrder\Checkpoints\EntryPoints\OuterMiddleware;
use Witness\Parcels\Application\ParcelQueries;
use Witness\Parcels\Application\ParcelView;
use Witness\Parcels\Domain\Parcel;
use Witness\Parcels\Domain\ParcelCounts;
use Witness\Parcels\Infrastructure\Counting\SqlParcelCounts;
use Witness\Parcels\Infrastructure\SqlParcelQueries;

final class ProjectFolderTest extends TestCase
{
    public function testReadsTheRoutesOfEachDomain(): void
    {
        $paths = self::paths(__DIR__ . '/../Witness');

        self::assertContains('/v1/countries/{countryCode}', $paths);
        self::assertContains('/v1/visits', $paths, 'In a folder of its layer');
    }

    public function testStartsWithoutAnyDomain(): void
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir("{$root}/src", recursive: true);

        self::assertSame([], new ProjectFolder($root)->routeFiles());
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

        self::assertSame(['/v1/1', '/v1/0'], self::paths($root));
    }

    public function testReadsAFileThatOnlyHasAGlobalMiddleware(): void
    {
        $code = '<?php Orbel\Routing\Route::globalMiddleware(' . OuterMiddleware::class . '::class);';
        $root = NewProject::with('src/Shop/EntryPoints/ShopRoutes.php', $code);

        $files = new ProjectFolder($root)->routeFiles();

        self::assertSame([[OuterMiddleware::class]], array_column($files, 'globalMiddlewares'));
    }

    public function testFindsAnActionByItsName(): void
    {
        self::assertSame(WriteNote::class, self::accounts()->action('WriteNote'));
    }

    public function testRefusesAnActionThatNoDomainHas(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No domain has an action PaintNote in its folder Application (L26).');

        self::accounts()->action('PaintNote');
    }

    public function testKnowsThatAViewIsNotAnAction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No domain has an action NoteView');

        self::accounts()->action('NoteView');
    }

    public function testRefusesTheNameThatTwoDomainsGaveToAnAction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'Accounts\Notes\Application\Greet and Accounts\Users\Application\Greet have the same name.',
        );

        self::accounts()->action('Greet');
    }

    private static function accounts(): ProjectFolder
    {
        return new ProjectFolder((string) realpath(__DIR__ . '/../Witness/accounts'));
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

    /** @param list<string> $classes */
    #[TestWith(['Clerk', '<?php namespace Trial; final class Clerk {}', ['Trial\Clerk']], 'on one line')]
    #[TestWith(['Desk', "<?php // namespace Old;\nnamespace  Trial; interface Desk {}", ['Trial\Desk']], 'a contract')]
    #[TestWith(['Lamp', '<?php final class Lamp {}', ['Lamp']], 'without a namespace')]
    #[TestWith(['Taxes', '<?php throw new LogicException("It ran.");', []], 'only functions')]
    public function testNamesOnlyTheClassThatAFileDeclares(string $name, string $code, array $classes): void
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir("{$root}/src/Shop/Domain", recursive: true);
        file_put_contents("{$root}/src/Shop/Domain/{$name}.php", $code);
        $load = static function (string $class) use ($root): void {
            require "{$root}/src/Shop/Domain/" . basename(strtr($class, '\\', '/')) . '.php';
        };
        spl_autoload_register($load);

        try {
            self::assertSame($classes, new ProjectFolder($root)->classes());
        } finally {
            spl_autoload_unregister($load);
        }
    }

    public function testNamesTheClassesOfEachLayerThatRunsNothing(): void
    {
        $classes = new ProjectFolder((string) realpath(__DIR__ . '/../Witness'))->classes();

        self::assertContains(Parcel::class, $classes);
        self::assertContains(ParcelView::class, $classes);
        self::assertContains(SqlParcelCounts::class, $classes);
        self::assertSame([], preg_grep('/EntryPoints/', $classes));
    }

    /** @param class-string $contract */
    #[TestWith(['missing', Missing::class, 'No class of src/Labels/Infrastructure implements'], 'none')]
    #[TestWith(['double', Double::class, 'ScreenPrinter implement'], 'two')]
    #[TestWith(['double', Missing::class, 'so the core does not know which class to build'], 'another project')]
    public function testRefusesAnInterfaceWithoutOneClass(string $fault, string $contract, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        new ProjectFolder((string) realpath(__DIR__ . "/../Witness/faults/{$fault}"))->implementation($contract);
    }

    #[TestWith(['use Orbel\Security\Crypt;', true], 'alone')]
    #[TestWith(['use Orbel\Security\{Password, Crypt};', true], 'in a group')]
    #[TestWith(['use Orbel\{Security\Crypt};', true], 'in a larger group')]
    #[TestWith(['use Orbel\Security; Security\Crypt::encrypt($key);', true], 'by its folder')]
    #[TestWith(['use Orbel\Security as Safe; Safe\Crypt::encrypt($key);', true], 'by another name of its folder')]
    #[TestWith(['\Orbel\Security\Crypt::encrypt($key);', true], 'by its full name')]
    #[TestWith(['use orbel\security\crypt;', true], 'in small letters')]
    #[TestWith(['/* use Orbel\Security\Crypt; */', false], 'in a comment')]
    #[TestWith(['use Orbel\Security\Password; use Shop\Crypt;', false], 'another class with its name')]
    public function testSaysWhetherAProjectCallsAClassOfTheCore(string $code, bool $calls): void
    {
        $project = NewProject::with('src/Shop/Application/KeepKey.php', "<?php {$code}");

        self::assertSame($calls, new ProjectFolder($project)->calls('Security', 'Crypt'));
    }

    public function testRefusesAFolderThatIsNotAProject(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(L23)');

        new ProjectFolder(__DIR__)->routeFiles();
    }

    /** @return list<string> */
    private static function paths(string $root): array
    {
        $routes = array_merge(...array_column(new ProjectFolder($root)->routeFiles(), 'routes'));

        return array_map(static fn(Route $route): string => $route->path, $routes);
    }
}
