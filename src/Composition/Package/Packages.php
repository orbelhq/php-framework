<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use LogicException;
use Orbel\Http\Server\Tools\ToolServer;
use Orbel\Jobs\Listen;
use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Persistence\Migration\Renewal;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\AccountPart;
use Orbel\Security\SignIn\Mfa;
use Orbel\Security\TokenVerifier;

/**
 * The packages that the project uses, by their lines or by a route. The others bring nothing, even installed (K10).
 *
 * @internal
 */
final readonly class Packages
{
    /** @param list<Package> $used */
    private function __construct(private array $used) {}

    /** @param list<class-string<Package>> $installed */
    public static function of(array $installed, ProjectLines $project): self
    {
        $used = array_map(static fn(string $package): ?Package => self::declared($package, $project), $installed);

        if ($project->hasTool() && !array_any($installed, self::answersTools(...))) {
            throw new LogicException(
                '->tool() needs the package mcp, which is not installed. Run: orbel add mcp (U2).',
            );
        }

        return new self(array_values(array_filter($used, static fn(?Package $one): bool => $one !== null)));
    }

    /** @param class-string<Package> $package */
    private static function declared(string $package, ProjectLines $project): ?Package
    {
        $its = $project->filesOf($package);

        $isOnARoute = $project->hasRouteTo($package::routeActions())
            || ($project->hasTool() && self::answersTools($package));

        if ($its === [] && !$isOnARoute) {
            return null;
        }

        return count($its) < 2 ? $package::declaredIn(array_first($its), $project->settings) : throw new LogicException(
            implode(' and ', array_column($its, 'name')) . ' hold the lines of the same package. '
            . 'Write them all in one file (K10).',
        );
    }

    /** @param class-string<Package> $package */
    private static function answersTools(string $package): bool
    {
        return is_subclass_of($package, ToolPackage::class);
    }

    /** @param class-string<Package> $package */
    public static function isOf(string $package, string $file): bool
    {
        return basename($file) === $package::file();
    }

    /**
     * @param list<class-string<Package>> $installed
     * @return list<string>
     */
    public static function settingNames(array $installed): array
    {
        return array_merge(...array_map(static fn(string $package): array => $package::settingNames(), $installed));
    }

    /**
     * @param list<class-string<Package>> $installed
     * @return array<string, string>
     */
    public static function testSettings(array $installed): array
    {
        return array_merge(...array_map(static fn(string $package): array => $package::testSettings(), $installed));
    }

    /**
     * @param list<Route> $routes the ones of the project
     * @return list<Route> with the ones of the packages
     */
    public function addRoutesTo(array $routes): array
    {
        $all = array_merge(
            $routes,
            ...array_map(static fn(Package $one): array => $one->routes(), $this->used),
        );

        foreach ($this->used as $package) {
            $package->completeRoutes($all);
        }

        return $all;
    }

    public function useSessions(): bool
    {
        return array_any($this->used, static fn(Package $one): bool => $one->usesSessions());
    }

    public function useOutsideAccounts(): bool
    {
        return array_any($this->used, static fn(Package $one): bool => $one->usesOutsideAccounts());
    }

    public function tokenVerifier(): ?TokenVerifier
    {
        $given = array_map(static fn(Package $one): ?TokenVerifier => $one->tokenVerifier(), $this->used);

        return array_find($given, static fn(?TokenVerifier $one): bool => $one !== null);
    }

    /** @return ?ToolServer null when no route is a tool */
    public function toolServer(ToolServices $core): ?ToolServer
    {
        return array_find($this->used, static fn(Package $one): bool => $one instanceof ToolPackage)
            ?->toolServer($core);
    }

    /** @return list<PackageTable> */
    public function tables(): array
    {
        return array_merge(...array_map(static fn(Package $one): array => $one->tables(), $this->used));
    }

    /** @return list<OldRows> what the core cleans in these tables */
    public function oldRows(): array
    {
        return array_values(array_filter(
            array_column($this->tables(), 'oldRows'),
            static fn(?OldRows $rows): bool => $rows !== null,
        ));
    }

    /** @return list<class-string> */
    public function events(): array
    {
        return array_merge(...array_map(static fn(Package $one): array => $one->events(), $this->used));
    }

    /** @return list<Listen> */
    public function listeners(): array
    {
        return array_merge(...array_map(static fn(Package $one): array => $one->listeners(), $this->used));
    }

    /** @return list<class-string> */
    public function teamActions(): array
    {
        return array_merge(...array_map(static fn(Package $one): array => $one->teamActions(), $this->used));
    }

    public function mfa(Transaction $transaction): ?Mfa
    {
        $asked = array_map(static fn(Package $one): ?Mfa => $one->mfa($transaction), $this->used);

        return array_find($asked, static fn(?Mfa $one): bool => $one !== null);
    }

    /** @return list<AccountPart> */
    public function accountParts(Transaction $transaction): array
    {
        return array_merge(...array_map(
            static fn(Package $one): array => $one->accountParts($transaction),
            $this->used,
        ));
    }

    /** @return list<AccountPart> */
    public function partsEndedByNewPassword(Transaction $transaction, Outbox $outbox): array
    {
        return array_merge(...array_map(
            static fn(Package $one): array => $one->partsEndedByNewPassword($transaction, $outbox),
            $this->used,
        ));
    }

    /** @return list<Renewal> */
    public function renewals(Transaction $transaction): array
    {
        return array_merge(...array_map(static fn(Package $one): array => $one->renewals($transaction), $this->used));
    }

    /** @return list<class-string> */
    public function received(): array
    {
        return array_merge(...array_map(static fn(Package $one): array => $one->received(), $this->used));
    }

    /**
     * @param array<class-string, object> $objectsOfTheCore that no package replaces
     * @return array<class-string, object>
     */
    public function objects(array $objectsOfTheCore, Services $core): array
    {
        $objects = [];

        foreach ($this->used as $package) {
            $new = $package->objects($core);
            $twice = array_key_first(array_intersect_key($new, [...$objectsOfTheCore, ...$objects]));
            $twice === null || throw new LogicException(
                $package::class . " gives {$twice}, which is already there (K8).",
            );
            $objects += $new;
        }

        return $objects;
    }
}
