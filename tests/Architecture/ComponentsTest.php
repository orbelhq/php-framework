<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use FilesystemIterator;
use Orbel\Domain\Error\DomainError;
use Orbel\Domain\Error\Invalid;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class ComponentsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../';

    /** Each line is a decision: does this folder need the other one, by its name and by what it is for? */
    private const array ALLOWED = [
        'ApiKeys' => [
            'Application', 'Domain', 'Http/Message', 'Observability', 'Persistence', 'Routing', 'Security',
            'Validation',
        ],
        'Application' => ['Decimal', 'Domain'],
        'Cache' => ['Application', 'Observability', 'Persistence', 'Redis'],
        'Clock' => [],
        'Composition' => [
            'ApiKeys', 'Application', 'Cache', 'Config', 'Console', 'Container', 'Discovery', 'Files', 'Filesystem',
            'Http/Client', 'Http/Message', 'Http/Server', 'Jobs', 'Lock', 'Notifications', 'Observability', 'OpenApi',
            'Package', 'Persistence', 'Redis', 'Routing', 'Security', 'Webhooks',
        ],
        'Config' => ['Observability'],
        'Console' => [
            'Application', 'Config', 'Files', 'Http/Message', 'Jobs', 'Observability', 'Persistence', 'Routing',
            'Security', 'Validation',
        ],
        'Container' => ['Application', 'Discovery'],
        'Decimal' => [],
        'Discovery' => [
            'ApiKeys', 'Application', 'Config', 'Domain', 'Files', 'Jobs', 'Notifications', 'Package', 'Persistence',
            'Routing', 'Security', 'Webhooks',
        ],
        'Domain' => [],
        'Files' => ['Domain', 'Http/Message', 'Observability', 'Persistence', 'Validation'],
        // The disk or S3 keeps the files of a project, and S3 the copies of its database.
        'Filesystem' => ['Config', 'Domain', 'Files', 'Http/Client', 'Observability', 'Persistence'],
        'Http/Client' => ['Application', 'Clock', 'Files', 'Http/Message', 'Observability', 'Validation'],
        'Http/Message' => ['Validation'],
        'Http/Server' => [
            'ApiKeys', 'Application', 'Config', 'Decimal', 'Domain', 'Files', 'Http/Client', 'Http/Message', 'Lock',
            'Observability', 'Persistence', 'Redis', 'Routing', 'Security', 'Validation', 'Webhooks',
        ],
        'Jobs' => [
            'Application', 'Clock', 'Config', 'Domain', 'Files', 'Http/Client', 'Http/Message', 'Lock',
            'Observability', 'Persistence', 'Validation',
        ],
        'Lock' => ['Clock', 'Observability', 'Persistence', 'Redis'],
        // A device lasts as long as its session.
        'Notifications' => [
            'Application', 'Config', 'Domain', 'Http/Client', 'Http/Message', 'Jobs', 'Observability', 'Persistence',
            'Routing', 'Security', 'Validation',
        ],
        'Observability' => [],
        'OpenApi' => [
            'ApiKeys', 'Application', 'Decimal', 'Domain', 'Files', 'Http/Server', 'Routing', 'Security', 'Validation',
        ],
        'Package' => ['Config', 'Jobs', 'Persistence', 'Routing', 'Security'],
        'Persistence' => ['Application', 'Decimal', 'Domain', 'Observability'],
        'Redis' => ['Observability'],
        'Routing' => ['Application', 'Clock', 'Domain', 'Http/Message', 'Observability', 'Persistence', 'Security'],
        'Security' => ['Application', 'Clock', 'Domain', 'Observability', 'Persistence', 'Redis'],
        // A test runs the whole project, so it needs the class that connects the folders.
        'Testing' => [
            'Application', 'Clock', 'Composition', 'CompositionRoot', 'Config', 'Discovery', 'Domain', 'Files',
            'Http/Client', 'Http/Message', 'Http/Server', 'Jobs', 'Observability', 'Package', 'Persistence', 'Security',
        ],
        'Validation' => ['Application', 'Decimal', 'Domain'],
        'Webhooks' => [
            'Application', 'Config', 'Domain', 'Http/Client', 'Http/Message', 'Jobs', 'Persistence', 'Routing',
            'Validation',
        ],
    ];

    public function testAFolderUsesOnlyTheFoldersThatItNeeds(): void
    {
        self::assertSame(self::ALLOWED, self::neighbours());
    }

    public function testOnlyTheStartOfTheCoreIsOutsideOfAFolder(): void
    {
        $folders = array_map(static fn(Component $one): string => "src/{$one->name}/", Component::all());
        $outside = array_filter(self::sources(), static fn(string $file): bool => !array_any(
            $folders,
            static fn(string $folder): bool => str_starts_with($file, $folder),
        ));
        sort($outside);

        self::assertSame(['src/CompositionRoot.php', 'src/Orbel.php'], $outside);
    }

    public function testAFolderDeclaresTheFoldersThatItUses(): void
    {
        foreach (Component::all() as $component) {
            $used = array_map(Component::package(...), $component->neighbours());
            sort($used);

            self::assertSame($used, array_values(array_filter($component->requirements(), self::isOurs(...))));
        }
    }

    public function testNoFolderDependsOnOneThatDependsOnIt(): void
    {
        $waiting = self::neighbours();

        do {
            $names = array_keys($waiting);
            $free = array_filter($waiting, static fn(array $used): bool => array_intersect($used, $names) === []);
            $waiting = array_diff_key($waiting, $free);
        } while ($free !== []);

        self::assertSame([], $waiting);
    }

    public function testOnlyTheDomainHasTheErrorsOfABusiness(): void
    {
        $classes = array_merge(...array_map(static fn(Component $one): array => $one->classes(), Component::all()));
        $errors = array_filter($classes, static fn(string $class): bool => is_subclass_of($class, DomainError::class));
        $lost = array_filter($errors, static fn(string $class): bool => !str_starts_with($class, 'Orbel\\Domain\\'));

        self::assertContains(Invalid::class, $errors);
        self::assertSame([], $lost);
    }

    public function testTheFrameworkReplacesEachFolder(): void
    {
        $packages = array_map(static fn(Component $one): string => Component::package($one->name), Component::all());
        $replaced = Manifest::read('composer.json')->content['replace'] ?? null;

        self::assertSame(array_fill_keys($packages, 'self.version'), $replaced);
    }

    public function testTheFrameworkRequiresWhatItsFoldersRequire(): void
    {
        $byFolder = array_map(static fn(Component $one): array => $one->requirements(), Component::all());
        $required = array_merge(...$byFolder);
        $outside = array_filter(array_unique($required), static fn(string $package): bool => !self::isOurs($package));

        self::assertEqualsCanonicalizing(Manifest::read('composer.json')->requirements(), array_values($outside));
    }

    /** @return list<string> such as `src/Decimal/Decimal.php` */
    private static function sources(): array
    {
        $folder = new RecursiveDirectoryIterator(self::ROOT . 'src', FilesystemIterator::SKIP_DOTS);
        $paths = array_filter(array_keys(iterator_to_array(new RecursiveIteratorIterator($folder))), is_string(...));
        $files = array_filter($paths, static fn(string $path): bool => str_ends_with($path, '.php'));

        return array_values(array_map(static fn(string $path): string => substr($path, strlen(self::ROOT)), $files));
    }

    /** @return array<string, list<string>> by folder */
    private static function neighbours(): array
    {
        $neighbours = [];

        foreach (Component::all() as $component) {
            $neighbours[$component->name] = $component->neighbours();
        }

        return $neighbours;
    }

    private static function isOurs(string $package): bool
    {
        return str_starts_with($package, 'orbel/');
    }
}
