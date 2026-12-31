<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Composition\Package\DeclaredFile;
use Orbel\Composition\Package\Package;
use Orbel\Composition\Package\PackageTable;
use Orbel\Composition\Package\Services;
use Orbel\Config\Settings;
use Orbel\Jobs\JobCollector;
use Orbel\Jobs\Listen;
use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Security\SignIn\FinishSignIn;
use Orbel\Security\SignIn\Mfa;
use Orbel\Security\TokenVerifier;
use Orbel\Security\UserProvider;
use Orbel\Tests\Security\Phones;
use Override;

/** An official package as the core sees it: the ways to sign in with the key of a door (K8). */
final readonly class KeyringPackage implements Package
{
    private function __construct(private Keyring $lines, private string $color) {}

    #[Override]
    public static function file(): string
    {
        return 'Keyrings.php';
    }

    #[Override]
    public static function settingNames(): array
    {
        return ['KEYRING_COLOR'];
    }

    #[Override]
    public static function testSettings(): array
    {
        return ['KEYRING_COLOR' => 'silver'];
    }

    #[Override]
    public static function routeActions(): array
    {
        return [LoseKey::class];
    }

    #[Override]
    public static function declaredIn(?DeclaredFile $file, Settings $settings): self
    {
        $color = $settings->withUsual(['KEYRING_COLOR' => 'gold'])->text('KEYRING_COLOR');

        return new self($file === null ? new Keyring() : Keyring::readIn($file), $color);
    }

    #[Override]
    public function routes(): array
    {
        return RouteCollector::in(function (): void {
            Route::post('/v1/key-sessions', SignInWithKey::class, 201)->public()->limitSignInAttempts('code');
            Route::get('/v1/key-count', CountKeys::class)->public();
            Route::post('/v1/key-moves', MoveKey::class, 202)
                ->public()
                ->header('Authorization', 'authorization');

            if (!$this->lines->asksSecondProof) {
                return;
            }

            Route::post('/v1/mfa-sessions', FinishSignIn::class, 201)->public()->outsideTransaction();
            Route::post('/v1/second-keys', AddSecondKey::class, 204)->public()->outsideTransaction();
        }, self::class)->routes;
    }

    #[Override]
    public function completeRoutes(array $routes): void
    {
        foreach ($routes as $route) {
            if ($route->action === LoseKey::class) {
                $route->recentLogin();
            }
        }
    }

    #[Override]
    public function usesSessions(): bool
    {
        return true;
    }

    #[Override]
    public function usesOutsideAccounts(): bool
    {
        return false;
    }

    #[Override]
    public function tokenVerifier(): ?TokenVerifier
    {
        return null;
    }

    #[Override]
    public function tables(): array
    {
        $oldRows = new OldRows('door_keys', 'code', 'ends_at');

        return [new PackageTable(__DIR__ . '/stubs/create_door_keys.sql', 'orbel add keyring', $oldRows)];
    }

    #[Override]
    public function events(): array
    {
        return [KeyLost::class];
    }

    #[Override]
    public function listeners(): array
    {
        $listeners = JobCollector::in(static function (): void {
            Listen::to('KeyLost', ForgetKey::class);
        }, self::class, 'Keyring');

        return JobCollector::only(Listen::class, $listeners, self::class);
    }

    #[Override]
    public function teamActions(): array
    {
        return [LoseKey::class];
    }

    #[Override]
    public function mfa(Transaction $transaction): ?Mfa
    {
        return $this->lines->asksSecondProof ? new Mfa(new Phones(['ada' => ['123456']]), []) : null;
    }

    #[Override]
    public function accountParts(Transaction $transaction): array
    {
        return [new DoorKeys($transaction, $this->color)];
    }

    #[Override]
    public function partsEndedByNewPassword(Transaction $transaction, Outbox $outbox): array
    {
        return [new LentKeys($outbox)];
    }

    #[Override]
    public function renewals(Transaction $transaction): array
    {
        return [new DoorKeys($transaction, $this->color)];
    }

    #[Override]
    public function received(): array
    {
        return [LentKeys::class];
    }

    #[Override]
    public function objects(Services $core): array
    {
        $sessions = $core->project->sessionsFor(SignInWithKey::class);
        $users = $core->project->ownObjectOf(UserProvider::class, 'J64');

        return [
            ...($core->secondProofs === null ? [] : [
                AddSecondKey::class => new AddSecondKey($core->transaction, $core->counter, $core->secondProofs),
            ]),
            CountKeys::class => new CountKeys($core->reads),
            MoveKey::class => new MoveKey($users, $core->callers),
            SignInWithKey::class => new SignInWithKey($core->transaction, $sessions, $users, $this->lines->doors),
            LoseKey::class => new LoseKey($core->outbox, $core->project->sessionsFor(LoseKey::class)),
            LentKeys::class => new LentKeys($core->outbox),
            ForgetKey::class => new ForgetKey($core->transaction),
        ];
    }
}
