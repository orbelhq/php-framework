<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Toolbox;

use Orbel\Composition\Package\DeclaredFile;
use Orbel\Composition\Package\Services;
use Orbel\Composition\Package\ToolPackage;
use Orbel\Composition\Package\ToolServices;
use Orbel\Config\Settings;
use Orbel\Http\Server\Tools\ToolServer;
use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\SignIn\Mfa;
use Orbel\Security\TokenVerifier;
use Override;

/** An official package as the core sees it: it shows the tools of the caller at `/tools`, and calls one at `/call`. */
final readonly class ToolboxPackage implements ToolPackage
{
    #[Override]
    public static function file(): null
    {
        return null;
    }

    #[Override]
    public static function settingNames(): array
    {
        return [];
    }

    #[Override]
    public static function testSettings(): array
    {
        return [];
    }

    #[Override]
    public static function routeActions(): array
    {
        return [];
    }

    #[Override]
    public static function declaredIn(?DeclaredFile $file, Settings $settings): self
    {
        return new self();
    }

    #[Override]
    public function routes(): array
    {
        return [];
    }

    #[Override]
    public function completeRoutes(array $routes): void {}

    #[Override]
    public function usesSessions(): bool
    {
        return false;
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
        return [];
    }

    #[Override]
    public function events(): array
    {
        return [];
    }

    #[Override]
    public function listeners(): array
    {
        return [];
    }

    #[Override]
    public function teamActions(): array
    {
        return [];
    }

    #[Override]
    public function mfa(Transaction $transaction): ?Mfa
    {
        return null;
    }

    #[Override]
    public function accountParts(Transaction $transaction): array
    {
        return [];
    }

    #[Override]
    public function partsEndedByNewPassword(Transaction $transaction, Outbox $outbox): array
    {
        return [];
    }

    #[Override]
    public function renewals(Transaction $transaction): array
    {
        return [];
    }

    #[Override]
    public function received(): array
    {
        return [];
    }

    #[Override]
    public function objects(Services $core): array
    {
        return [];
    }

    #[Override]
    public function toolServer(ToolServices $core): ToolServer
    {
        return new Toolbox($core);
    }
}
