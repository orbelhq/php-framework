<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery;

use LogicException;
use Orbel\Composition\Package\DeclaredFile;
use Orbel\Composition\Package\Package;
use Orbel\Composition\Package\Packages;
use Orbel\Composition\Package\ProjectLines;
use Orbel\Config\CoreSettings;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\JobCollector;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Schedule;
use Orbel\Notifications\DeclaredChannels;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\RouteFile;

/**
 * What the files of `src/<Domain>/EntryPoints` declare: they only hold instructions, so the start runs them.
 *
 * @internal
 */
final readonly class EntryPoints
{
    private const string ROUTES = 'Routes.php';

    private const string LISTENERS = 'Listeners.php';

    private const string SCHEDULES = 'Schedules.php';

    private const string FILE_OF_AUTH = 'SignInMethods.php';

    private SourceFiles $sources;

    /** @param list<class-string<Package>> $installed the packages that can read a file of this folder */
    public function __construct(string $root, private array $installed)
    {
        $this->sources = new SourceFiles($root);

        if (!is_dir($this->sources->folder)) {
            throw new LogicException("{$root} has no folder src. Start from the root of a project (L23).");
        }

        $this->refuseUnreadFiles();
    }

    /** A package that is not there any more would take a protection away in silence (K10). */
    private function refuseUnreadFiles(): void
    {
        $read = array_filter(
            $this->sources->ofLayer('EntryPoints'),
            fn(string $file): bool => $this->isRead($file) || SourceFiles::classIn($file) !== '',
        );

        foreach (array_diff($this->sources->everyFileOf('EntryPoints'), $read) as $file) {
            throw new LogicException(self::adviceFor($file));
        }
    }

    private function isRead(string $file): bool
    {
        $isOfAPackage = array_any(
            $this->installed,
            static fn(string $package): bool => Packages::isOf($package, $file),
        );

        return $isOfAPackage || array_any(
            [self::ROUTES, self::LISTENERS, self::SCHEDULES],
            static fn(string $end): bool => str_ends_with($file, $end),
        );
    }

    private static function adviceFor(string $file): string
    {
        return basename($file) === self::FILE_OF_AUTH
            ? "{$file} needs the package auth, which is not installed. Run: orbel add auth (K10)."
            : "{$file}: nobody reads this file. Add the package that reads it, or correct its name: "
                . 'letters and digits, with Routes, Listeners or Schedules at the end, or the name of its class (K10).';
    }

    /** @return list<RouteFile> none in a project that has just been created */
    public function routeFiles(): array
    {
        return array_map($this->routesOf(...), $this->filesNamed(self::ROUTES));
    }

    /** @param list<Route> $routes the ones of the project */
    public function packages(CoreSettings $settings, array $routes): Packages
    {
        $files = array_map(
            static fn(string $file): DeclaredFile => new DeclaredFile($file),
            $this->sources->ofLayer('EntryPoints'),
        );

        return Packages::of($this->installed, new ProjectLines($files, $routes, $settings->ofTheProject));
    }

    /** The project that writes to nobody has no such file. */
    public function channels(): DeclaredChannels
    {
        $file = "{$this->sources->folder}Notifications/Infrastructure/Channels.php";

        return is_file($file)
            ? DeclaredChannels::in(static fn(): mixed => require $file)
            : new DeclaredChannels();
    }

    /** @return list<Listen> */
    public function listeners(): array
    {
        return $this->jobsIn(self::LISTENERS, Listen::class);
    }

    /** @return list<Schedule> */
    public function schedules(): array
    {
        return $this->jobsIn(self::SCHEDULES, Schedule::class);
    }

    /**
     * @template T of DeclaredJob
     * @param class-string<T> $kind
     * @return list<T>
     */
    private function jobsIn(string $end, string $kind): array
    {
        $jobs = [];

        foreach ($this->filesNamed($end) as $file) {
            array_push($jobs, ...JobCollector::only($kind, $this->jobsOf($file), $file));
        }

        return $jobs;
    }

    /** @return list<string> */
    private function filesNamed(string $end): array
    {
        $files = $this->sources->ofLayer('EntryPoints');

        return array_values(array_filter($files, static fn(string $file): bool => str_ends_with($file, $end)));
    }

    private function routesOf(string $file): RouteFile
    {
        return RouteCollector::in(static fn(): mixed => require $file, $file, $this->sources->domainOf($file));
    }

    /** @return non-empty-list<DeclaredJob> */
    private function jobsOf(string $file): array
    {
        return JobCollector::in(static fn(): mixed => require $file, $file, $this->sources->domainOf($file));
    }
}
