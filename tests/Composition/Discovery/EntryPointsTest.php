<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Discovery;

use LogicException;
use Orbel\Composition\Discovery\EntryPoints;
use Orbel\Routing\Route;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\NewProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RequestOrder\Checkpoints\EntryPoints\OuterMiddleware;
use Witness\Parcels\Application\ParcelQueries;

final class EntryPointsTest extends TestCase
{
    public function testReadsTheRoutesOfEachDomain(): void
    {
        $paths = self::paths(__DIR__ . '/../../Witness');

        self::assertContains('/v1/countries/{countryCode}', $paths);
        self::assertContains('/v1/visits', $paths, 'In a folder of its layer');
    }

    public function testStartsWithoutAnyDomain(): void
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir("{$root}/src", recursive: true);

        self::assertSame([], new EntryPoints($root, [])->routeFiles());
    }

    public function testReadsTheFilesOfRoutesInTheSameOrderAndNoOther(): void
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        $files = ['Late/OrderRoutes.php', 'BookRoutes.php', '._BookRoutes.php', '.history/BookRoutes.php'];

        foreach ($files as $position => $file) {
            $path = "{$root}/src/Shop/EntryPoints/{$file}";
            is_dir(dirname($path)) || mkdir(dirname($path), recursive: true);
            $route = "Orbel\\Routing\\Route::get('/v1/{$position}', %s::class, 'countTwice')->public();";
            file_put_contents($path, '<?php ' . sprintf($route, ParcelQueries::class));
        }

        self::assertSame(['/v1/1', '/v1/0'], self::paths($root));
    }

    #[TestWith(['Openings.php'], 'another name')]
    #[TestWith(['Shop-Routes.php'], 'a sign that no class can have')]
    #[TestWith(['ShopRoutes.inc'], 'not a file of PHP')]
    public function testRefusesAFileThatNobodyReads(string $file): void
    {
        $code = "<?php Orbel\\Routing\\Route::get('/v1/visits', Queries::class, 'listVisits');";
        $root = NewProject::with("src/Shop/EntryPoints/{$file}", $code);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("{$root}/src/Shop/EntryPoints/{$file}: nobody reads this file.");

        new EntryPoints($root, []);
    }

    public function testNamesThePackageThatIsMissing(): void
    {
        $code = '<?php Orbel\SignIn\SignInMethod::emailOtp();';
        $root = NewProject::with('src/Users/EntryPoints/SignInMethods.php', $code);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('needs the package auth, which is not installed. Run: orbel add auth (K10).');

        new EntryPoints($root, []);
    }

    #[TestWith(['final class'])]
    #[TestWith(['interface'])]
    #[TestWith(['trait'])]
    #[TestWith(['enum'])]
    public function testAcceptsTheClassesOfTheRoutes(string $kind): void
    {
        $code = "<?php namespace Shop\\EntryPoints; {$kind} Language {}";
        $root = NewProject::with('src/Shop/EntryPoints/Headers/Language.php', $code);

        self::assertSame([], new EntryPoints($root, [])->routeFiles());
    }

    public function testReadsAFileThatOnlyHasAGlobalMiddleware(): void
    {
        $code = '<?php Orbel\Routing\Route::globalMiddleware(' . OuterMiddleware::class . '::class);';
        $root = NewProject::with('src/Shop/EntryPoints/ShopRoutes.php', $code);

        $files = new EntryPoints($root, [])->routeFiles();

        self::assertSame([[OuterMiddleware::class]], array_column($files, 'globalMiddlewares'));
    }

    public function testReadsTheCompaniesOfTheNotifications(): void
    {
        $lines = new EntryPoints(__DIR__ . '/../../Witness/notifications', [])->channels()->byMethod;

        self::assertSame(['toSms' => 5, 'toWhatsapp' => 1], array_map(count(...), $lines));
    }

    public function testNeedsNoCompanyWithoutANotification(): void
    {
        self::assertSame([], new EntryPoints(__DIR__ . '/../../Witness', [])->channels()->byMethod);
    }

    public function testReadsTheListenersWithTheirDomain(): void
    {
        $listeners = new EntryPoints(__DIR__ . '/../../Witness/jobs', [])->listeners();

        self::assertSame(
            ['Archives' => 'ArchiveNote', 'Printing' => 'PrintNote', 'Statistics' => 'CountNote'],
            array_column($listeners, 'name', 'domain'),
        );
    }

    public function testReadsTheSchedulesWithTheirDomain(): void
    {
        $schedules = new EntryPoints(__DIR__ . '/../../Witness/schedules', [])->schedules();

        self::assertSame(
            [
                'RemindInvoice' => 'Invoices',
                'ReadMeter' => 'Meters',
                'RecordEvenHour' => 'Meters',
                'RecordOddHour' => 'Meters',
            ],
            array_column($schedules, 'domain', 'name'),
        );
    }

    public function testRefusesAScheduleAmongTheListeners(): void
    {
        $code = '<?php Orbel\Jobs\Schedule::daily("03:00", ' . CountBread::class . '::class);';
        $root = NewProject::with('src/Shop/EntryPoints/ShopListeners.php', $code);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('and a schedule in <Name>Schedules.php (F1).');

        new EntryPoints($root, [])->listeners();
    }

    public function testRefusesAFolderThatIsNotAProject(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(L23)');

        new EntryPoints(__DIR__, []);
    }

    /** @return list<string> */
    private static function paths(string $root): array
    {
        $routes = array_merge(...array_column(new EntryPoints($root, [])->routeFiles(), 'routes'));

        return array_map(static fn(Route $route): string => $route->path, $routes);
    }
}
