<?php

declare(strict_types=1);

namespace Orbel\Tests\Package\Keyring;

use Closure;
use Orbel\Package\Package;
use Orbel\Package\Services;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Override;

/** An official package as the core sees it: a table, an address and a way to sign in (K8). */
final readonly class KeyringPackage implements Package
{
    /** @param list<string> $doors */
    private function __construct(private array $doors) {}

    #[Override]
    public static function file(): string
    {
        return 'Keyrings.php';
    }

    #[Override]
    public static function declaredIn(Closure $file, string $name): self
    {
        return new self(Keyring::readIn($file, $name)->doors);
    }

    #[Override]
    public function routes(): array
    {
        return RouteCollector::in(static function (): void {
            Route::post('/v1/key-sessions', SignInWithKey::class, 201)->public()->limitSignInAttempts('code');
        }, self::class)->routes;
    }

    #[Override]
    public function opensSessions(): bool
    {
        return true;
    }

    #[Override]
    public function tables(): array
    {
        return [new KeyTable()];
    }

    #[Override]
    public function objects(Services $core): array
    {
        $sessions = $core->sessionsFor(SignInWithKey::class);

        return [SignInWithKey::class => new SignInWithKey($core->transaction, $sessions, $this->doors)];
    }
}
