<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Discovery;

use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Config\CoreSettings;
use Orbel\Persistence\Migration\RequiredTable;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Tests\NewProject;
use PHPUnit\Framework\TestCase;

final class ProjectNeedsTest extends TestCase
{
    public function testAsksForTheTablesOfTheSessionsWhenAnActionOpensOne(): void
    {
        self::assertSame(
            [
                TableModel::TransactionLocks,
                TableModel::RateLimits,
                TableModel::Locks,
                TableModel::ScheduledTasks,
                TableModel::FeatureFlags,
                TableModel::UserSessions,
                TableModel::SessionRevocations,
                TableModel::SessionStore,
                TableModel::PendingSignIns,
                TableModel::MfaEnrollments,
            ],
            self::tables('/accounts'),
        );
    }

    public function testAsksOnlyForTheTablesThatTheProjectUses(): void
    {
        self::assertSame([
            TableModel::TransactionLocks,
            TableModel::RateLimits,
            TableModel::Locks,
            TableModel::ScheduledTasks,
            TableModel::FeatureFlags,
        ], self::tables(''));
        self::assertSame(
            [
                TableModel::TransactionLocks,
                TableModel::RateLimits,
                TableModel::Locks,
                TableModel::ScheduledTasks,
                TableModel::IdempotencyKeys,
                TableModel::FeatureFlags,
            ],
            self::tables('', ['IDEMPOTENCY_STORE' => 'database']),
        );
    }

    public function testAsksForNoTableOfTheKeysThatRedisHolds(): void
    {
        $settings = ['IDEMPOTENCY_STORE' => 'redis', 'REDIS_URL' => 'redis://cache'];

        self::assertNotContains(TableModel::IdempotencyKeys, self::tables('', $settings));
    }

    public function testAsksForNoTableOfTheSessionsThatRedisHolds(): void
    {
        $tables = self::tables('/accounts', ['SESSION_STORE' => 'redis', 'REDIS_URL' => 'redis://cache']);

        self::assertNotContains(TableModel::UserSessions, $tables);
        self::assertContains(TableModel::SessionStore, $tables);
    }

    public function testAsksForTheTableOfTheBackgroundWorkWhenThereIsAListener(): void
    {
        self::assertContains(TableModel::BackgroundJobs, self::tables('/jobs'));
    }

    public function testRefusesAClosedRouteWhenNoActionSignsIn(): void
    {
        $folder = NewProject::with('src/Shop/EntryPoints/ShopRoutes.php', <<<'PHP'
            <?php
            use Orbel\Security\Sessions;
            final class CloseShop
            {
                public function __construct(private Sessions $sessions) {}

                public function run(): void
                {
                    $this->sessions->endAll('ada');
                }
            }
            Orbel\Routing\Route::post('/v1/closings', CloseShop::class, 204);
            PHP);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('POST /v1/closings is for a signed in user, and nobody can sign in.');

        new ProjectNeeds(new CoreSettings([]), new ProjectFolder($folder));
    }

    public function testAcceptsAClosedRouteWhenTheProjectRecognizesItsCallers(): void
    {
        $folder = NewProject::with('src/Shop/EntryPoints/ShopRoutes.php', <<<'PHP'
            <?php
            final class OpenShop
            {
                public function run(Orbel\Application\Caller $caller): void {}
            }
            Orbel\Routing\Route::post('/v1/openings', OpenShop::class, 204)->accepts('StaffCallers');
            PHP);

        $needs = new ProjectNeeds(new CoreSettings([]), new ProjectFolder($folder));

        self::assertSame(['StaffCallers'], $needs->ownCallers);
        self::assertSame(['/v1/openings'], array_column($needs->routes, 'path'));
    }

    public function testRefusesTwoWaysToProveWhoCallsAlsoWhenNobodySignsIn(): void
    {
        $folder = NewProject::with('src/Shop/EntryPoints/ShopRoutes.php', <<<'PHP'
            <?php
            final class LockShop
            {
                public function run(Orbel\Application\Caller $caller): void {}
            }
            Orbel\Routing\Route::post('/v1/locks', LockShop::class, 204)
                ->accepts(Orbel\Security\ApiKeys\SignedRequests::class)
                ->accepts('StaffCallers');
            PHP);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('POST /v1/locks: a program signs its requests, or sends another proof.');

        new ProjectNeeds(new CoreSettings([]), new ProjectFolder($folder));
    }

    public function testAsksForTheTableOfTheCacheOnlyWhenTheDatabaseKeepsIt(): void
    {
        self::assertContains(TableModel::Cache, self::tables('/cache', ['CACHE_STORE' => 'database']));
        self::assertNotContains(TableModel::Cache, self::tables('/cache', ['CACHE_STORE' => 'redis']));
    }

    public function testAsksForTheTableOfTheApiKeysWhenARouteAcceptsThem(): void
    {
        self::assertContains(TableModel::ApiKeys, self::tables('/api-keys'));
        self::assertNotContains(TableModel::ApiKeys, self::tables('/accounts'));
    }

    public function testAsksForTheTableOfTheNoncesWhenARouteAcceptsSignedRequests(): void
    {
        self::assertContains(TableModel::SignatureNonces, self::tables('/api-keys'));
        self::assertNotContains(TableModel::SignatureNonces, self::tables('/accounts'));
    }

    public function testAsksForTheKeyThatHidesTheSecretsOfTheSignatures(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ENCRYPTION_KEY is missing');

        $project = new ProjectFolder(dirname(__DIR__, 2) . '/Witness/api-keys');
        new ProjectNeeds(new CoreSettings([]), $project)->encryptionKeys();
    }

    public function testAsksForTheTableOfTheWebhooksWhenAServiceSendsThem(): void
    {
        self::assertContains(TableModel::ReceivedWebhooks, self::tables('/webhooks'));
    }

    public function testAsksForTheTableOfTheDevicesUnlessTheProjectKeepsThem(): void
    {
        self::assertContains(TableModel::PushDevices, self::tables('/newsroom'));
        self::assertNotContains(TableModel::PushDevices, self::tables('/radio'));
        self::assertNotContains(TableModel::PushDevices, self::tables('/notifications'));
    }

    public function testAsksForTheTablesOfTheFilesWhenAnActionReceivesOne(): void
    {
        self::assertContains(TableModel::StoredFiles, self::tables('/files'));
        self::assertNotContains(TableModel::StoredFiles, self::tables('/accounts'));
    }

    public function testKeepsTheJobsOfTheWebhooksThatAProjectSends(): void
    {
        $project = new ProjectFolder(dirname(__DIR__, 2) . '/Witness/webhooks');

        $jobs = array_column(new ProjectNeeds(new CoreSettings([]), $project)->jobs(), 'name');

        self::assertSame(['StopSubscriber', 'SendWebhook'], $jobs);
        self::assertContains(TableModel::BackgroundJobs, self::tables('/webhooks'));
    }

    /**
     * @param array<string, string> $settings
     * @return list<RequiredTable>
     */
    private static function tables(string $witness, array $settings = []): array
    {
        $project = new ProjectFolder(dirname(__DIR__, 2) . "/Witness{$witness}");

        return new ProjectNeeds(new CoreSettings($settings), $project)->tables();
    }
}
