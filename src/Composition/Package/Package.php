<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use Orbel\Config\Settings;
use Orbel\Jobs\Listen;
use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Persistence\Migration\Renewal;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\AccountPart;
use Orbel\Security\SignIn\Mfa;
use Orbel\Security\TokenVerifier;

/**
 * What an official package adds to a project that writes its lines (K8, K10).
 *
 * @internal
 */
interface Package
{
    /** @return ?string the file of `EntryPoints` that holds its lines, such as `SignInMethods.php`, if it has one */
    public static function file(): ?string;

    /** @return list<string> the names of its settings, to correct one that is almost right (L9) */
    public static function settingNames(): array;

    /** @return array<string, string> what a test of the project receives for the settings that it does not give */
    public static function testSettings(): array;

    /** @return list<class-string> the actions that a route of the project can name, such as `ForgotPassword` */
    public static function routeActions(): array;

    /**
     * Runs the lines of the project. A missing setting is only refused by what needs it: the list of the routes is
     * asked without any (A2).
     *
     * @param ?DeclaredFile $file null when the project only names its actions on routes
     */
    public static function declaredIn(?DeclaredFile $file, Settings $settings): self;

    /** @return list<Route> */
    public function routes(): array;

    /**
     * Adds to the routes that name its actions what these actions need, so that the project does not (T8, J30).
     *
     * @param list<Route> $routes all the ones of the project
     */
    public function completeRoutes(array $routes): void;

    /** @return bool whether one of its actions receives `Sessions`, to open one or to end them */
    public function usesSessions(): bool;

    /** @return bool whether the users have their account in another service, and so no session here */
    public function usesOutsideAccounts(): bool;

    /** @return ?TokenVerifier null when it does not know the tokens of another service */
    public function tokenVerifier(): ?TokenVerifier;

    /** @return list<PackageTable> */
    public function tables(): array;

    /** @return list<class-string> what its actions record */
    public function events(): array;

    /** @return list<Listen> */
    public function listeners(): array;

    /** @return list<class-string> the actions that `orbel run` finds, for the team of the project */
    public function teamActions(): array;

    /** @return ?Mfa null when its lines ask no second proof */
    public function mfa(Transaction $transaction): ?Mfa;

    /** @return list<AccountPart> */
    public function accountParts(Transaction $transaction): array;

    /** @return list<AccountPart> what a new password ends too, and what `endAll` leaves in place (J32) */
    public function partsEndedByNewPassword(Transaction $transaction, Outbox $outbox): array;

    /** @return list<Renewal> */
    public function renewals(Transaction $transaction): array;

    /** @return list<class-string> the only ones of its objects that a class of the project can receive (K11) */
    public function received(): array;

    /** @return array<class-string, object> such as its actions, its notifications, and what a project receives */
    public function objects(Services $core): array;
}
