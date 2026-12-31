<?php

declare(strict_types=1);

namespace Orbel\Package;

use Closure;
use Orbel\Persistence\Migration\RequiredTable;
use Orbel\Persistence\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\Mfa;

/**
 * What an official package adds to a project that writes its lines (K8, K10).
 *
 * @internal
 */
interface Package
{
    /** @return string the file of `EntryPoints` that holds its lines, such as `SignInMethods.php` */
    public static function file(): string;

    /**
     * @param Closure(): mixed $file runs the lines of the project
     * @param string $name the path of this file, for the person who corrects it
     */
    public static function declaredIn(Closure $file, string $name): self;

    /** @return list<Route> */
    public function routes(): array;

    /** @return bool whether one of its actions receives `Sessions` */
    public function opensSessions(): bool;

    /** @return list<RequiredTable> */
    public function tables(): array;

    /** @return ?Mfa null when its lines ask no second proof */
    public function mfa(Transaction $transaction): ?Mfa;

    /** @return array<class-string, object> the actions of its routes, and what a project can receive from it */
    public function objects(Services $core): array;
}
