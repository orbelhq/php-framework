<?php

declare(strict_types=1);

namespace Orbel\Package;

use LogicException;
use Orbel\Persistence\Migration\RequiredTable;
use Orbel\Persistence\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\Mfa;

/**
 * The packages whose lines the project wrote. The others bring nothing, even installed by another package (K10).
 *
 * @internal
 */
final readonly class Packages
{
    /** @param list<Package> $used */
    private function __construct(private array $used) {}

    /**
     * @param list<class-string<Package>> $installed
     * @param list<string> $files the ones of `EntryPoints`
     */
    public static function of(array $installed, array $files): self
    {
        $used = array_map(static fn(string $package): ?Package => self::declared($package, $files), $installed);

        return new self(array_values(array_filter($used, static fn(?Package $one): bool => $one !== null)));
    }

    /**
     * @param class-string<Package> $package
     * @param list<string> $files
     */
    private static function declared(string $package, array $files): ?Package
    {
        $its = array_values(array_filter(
            $files,
            static fn(string $file): bool => self::isOf($package, $file),
        ));

        return match (count($its)) {
            0 => null,
            1 => $package::declaredIn(static fn(): mixed => require $its[0], $its[0]),
            default => throw new LogicException(
                implode(' and ', $its) . ' hold the lines of the same package. Write them all in one file (K10).',
            ),
        };
    }

    /** @param class-string<Package> $package */
    public static function isOf(string $package, string $file): bool
    {
        return basename($file) === $package::file();
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return array_merge(...array_map(static fn(Package $one): array => $one->routes(), $this->used));
    }

    public function openSessions(): bool
    {
        return array_any($this->used, static fn(Package $one): bool => $one->opensSessions());
    }

    /** @return list<RequiredTable> */
    public function tables(): array
    {
        return array_merge(...array_map(static fn(Package $one): array => $one->tables(), $this->used));
    }

    public function mfa(Transaction $transaction): ?Mfa
    {
        $asked = array_map(static fn(Package $one): ?Mfa => $one->mfa($transaction), $this->used);

        return array_find($asked, static fn(?Mfa $one): bool => $one !== null);
    }

    /**
     * @param array<class-string, object> $objects the ones of the core, that no package replaces
     * @return array<class-string, object>
     */
    public function addTo(array $objects, Services $core): array
    {
        foreach ($this->used as $package) {
            $new = $package->objects($core);
            $twice = array_key_first(array_intersect_key($new, $objects));
            $twice === null || throw new LogicException(
                $package::class . " gives {$twice}, which is already there (K8).",
            );
            $objects += $new;
        }

        return $objects;
    }
}
