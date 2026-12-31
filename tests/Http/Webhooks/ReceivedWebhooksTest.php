<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use Orbel\Http\Webhooks\ReceivedWebhooks;
use Orbel\Persistence\Row;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ReceivedWebhooksTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKnowsAMessageThatCameBefore(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::assertTrue(self::add($base, 'msg_1'));
        self::assertFalse(self::add($base, 'msg_1'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesTwoNumbersApartWhenOnlyTheirCapitalLettersChange(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::assertTrue(self::add($base, 'msg_a'));
        self::assertTrue(self::add($base, 'msg_A'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheSameNumberOfTwoServices(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::assertTrue(self::add($base, 'msg_1'));
        self::assertTrue(self::add($base, 'msg_1', '/v1/webhooks/cards'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesANumberAwayAfterThirtyDays(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::add($base, 'msg_old');
        self::change($base, "SET received_at = '{$base->hoursAgo(721)}'");
        self::add($base, 'msg_recent');
        self::change($base, "SET received_at = '{$base->hoursAgo(719)}' WHERE received_at > '{$base->hoursAgo(1)}'");

        ReceivedWebhooks::oldRows()->removeBatch($base->transaction);

        $left = $base->reads()->rows('SELECT webhook_hash FROM received_webhooks');
        self::assertSame(
            [hash('sha256', "/v1/webhooks/bank\nmsg_recent")],
            array_map(static fn(Row $row): string => $row->text('webhook_hash'), $left),
        );
    }

    private static function add(TestDatabase $base, string $id, string $path = '/v1/webhooks/bank'): bool
    {
        $received = new ReceivedWebhooks($base->transaction);

        return $base->transaction->run(
            static fn(): bool => $received->add($path, $id, $base->transaction->currentTime()),
        );
    }

    private static function change(TestDatabase $base, string $change): void
    {
        $base->transaction->run(
            static fn(): int => $base->transaction->execute("UPDATE received_webhooks {$change}"),
        );
    }
}
