<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use Orbel\Domain\Error\DomainError;
use Orbel\Domain\Error\Invalid;
use PHPUnit\Framework\TestCase;

final class ComponentsTest extends TestCase
{
    /** Each line is a decision: does this folder need the other one, by its name and by what it is for? */
    private const array ALLOWED = [
        'Action' => ['Domain'],
        'Config' => ['Observability'],
        'Console' => ['Config', 'Container', 'Http', 'Observability', 'Persistence', 'Routing'],
        'Container' => ['Action', 'Config', 'Http', 'Persistence', 'Routing'],
        'Domain' => [],
        'Http' => ['Action', 'Domain', 'Number', 'Observability', 'Persistence', 'Security', 'Validation'],
        'Number' => [],
        'Observability' => [],
        'Persistence' => ['Action', 'Domain', 'Number', 'Observability'],
        'Routing' => ['Action', 'Domain', 'Http', 'Observability', 'Persistence', 'Validation'],
        'Security' => [],
        'Validation' => ['Action', 'Domain', 'Number'],
    ];

    public function testAFolderUsesOnlyTheFoldersThatItNeeds(): void
    {
        self::assertSame(self::ALLOWED, self::neighbours());
    }

    public function testAFolderDeclaresTheFoldersThatItUses(): void
    {
        foreach (Component::all() as $component) {
            $used = array_map(Component::package(...), $component->neighbours());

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
