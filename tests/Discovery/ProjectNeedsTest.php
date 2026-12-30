<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery;

use Orbel\Config\Settings;
use Orbel\Discovery\ProjectFolder;
use Orbel\Discovery\ProjectNeeds;
use Orbel\Persistence\Migration\TableModel;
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
                TableModel::UserSessions,
                TableModel::SessionRevocations,
                TableModel::SessionStore,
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
            TableModel::FeatureFlags,
        ], self::tables(''));
        self::assertSame(
            [
                TableModel::TransactionLocks,
                TableModel::RateLimits,
                TableModel::Locks,
                TableModel::IdempotencyKeys,
                TableModel::FeatureFlags,
            ],
            self::tables('', ['IDEMPOTENCY_STORE' => 'database']),
        );
    }

    /**
     * @param array<string, string> $settings
     * @return list<TableModel>
     */
    private static function tables(string $witness, array $settings = []): array
    {
        $project = new ProjectFolder(dirname(__DIR__) . "/Witness{$witness}");

        return new ProjectNeeds(new Settings($settings), $project)->tables();
    }
}
