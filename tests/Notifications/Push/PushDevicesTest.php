<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Push;

use Orbel\Notifications\Push\PushDevices;
use Orbel\Notifications\PushAddress;
use Orbel\Security\Session\SqlSessions;
use Orbel\Tests\Notifications\SignedInDevices;
use Orbel\Tests\Persistence\CountedSource;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class PushDevicesTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheDevicesOfEachPerson(string $server): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates($server));
        $kept->add('ada', new PushAddress('phone', 'apns'));
        $kept->add('ada', new PushAddress('tablet', 'firebase'));
        $kept->add('tom', new PushAddress('watch', 'apns'));

        self::assertEqualsCanonicalizing(
            [new PushAddress('phone', 'apns'), new PushAddress('tablet', 'firebase')],
            $kept->devices->listByUser('ada'),
        );
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesADeviceToTheLastPersonWhoRegisteredIt(string $server): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates($server));
        $kept->add('ada', new PushAddress('phone', 'apns'));
        $kept->add('tom', new PushAddress('phone', 'apns'));

        self::assertSame([[], ['phone']], [$kept->of('ada'), $kept->of('tom')]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheLastDeviceOfASession(string $server): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates($server));
        $session = $kept->signIn('ada');

        $kept->register('ada', $session, new PushAddress('old', 'apns'));
        $kept->register('ada', $session, new PushAddress('new', 'apns'));

        self::assertSame(['new'], $kept->of('ada'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLosesTheDevicesOfASessionThatEnds(string $server): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates($server));
        $kept->add('ada', new PushAddress('phone', 'apns'));

        $kept->sessions->endAll('ada');

        self::assertSame([], $kept->of('ada'));
    }

    public function testKnowsTheSessionsThatRedisHolds(): void
    {
        $kept = SignedInDevices::withRedis(TestDatabase::withCrates('sqlite:'));
        $kept->add('ada', new PushAddress('phone', 'apns'));
        $kept->add('tom', new PushAddress('watch', 'apns'));

        self::assertSame(['phone'], $kept->of('ada'));
        $kept->sessions->endAll('ada');
        self::assertSame([], $kept->of('ada'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testForgetsADevice(string $server): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates($server));
        $kept->add('ada', $phone = new PushAddress('phone', 'apns'));

        $kept->base->transaction->run(static fn() => $kept->devices->forget($phone));

        self::assertSame([], $kept->of('ada'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesTheDevicesOfOldSessionsAway(string $server): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates($server));
        $kept->add('ada', new PushAddress('phone', 'apns'));
        $kept->add('tom', new PushAddress('watch', 'apns'));
        $kept->base->prepare("UPDATE push_devices SET expires_at = '2026-01-01 00:00:00' WHERE user_id = 'ada'");
        $kept->base->prepare("UPDATE push_devices SET expires_at = '2099-01-01 00:00:00' WHERE user_id = 'tom'");

        PushDevices::oldRows()->removeBatch($kept->base->transaction);

        self::assertSame(['tom'], $kept->sessions->values('SELECT user_id AS value FROM push_devices'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsOneOwnerWhenTwoPeopleRegisterADeviceAtOnce(string $server): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates($server));
        [$ofAda, $ofTom] = array_map($kept->signIn(...), ['ada', 'tom']);
        $phone = new PushAddress('phone', 'apns');

        $kept->atOnce(
            static fn() => $kept->devices->register('ada', $ofAda, $phone),
            static fn() => $kept->devices->register('tom', $ofTom, $phone),
        );

        self::assertSame(['tom'], $kept->sessions->values('SELECT user_id AS value FROM push_devices'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheLastDeviceWhenASessionRegistersTwoAtOnce(string $server): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates($server));
        $session = $kept->signIn('ada');

        $kept->atOnce(
            static fn() => $kept->devices->register('ada', $session, new PushAddress('phone', 'apns')),
            static fn() => $kept->devices->register('ada', $session, new PushAddress('tablet', 'apns')),
        );

        self::assertSame(['tablet'], $kept->of('ada'));
    }

    public function testReadsManyDevicesInTheSameNumberOfQueries(): void
    {
        $kept = SignedInDevices::on(TestDatabase::withCrates('sqlite:'));

        self::assertSame([[10, 2], [1_000, 2]], [self::countReads($kept, 10), self::countReads($kept, 1_000)]);
    }

    /** @return array{int, int} the devices, then the statements that they took */
    private static function countReads(SignedInDevices $kept, int $total): array
    {
        $kept->sessions->fill($total);
        $kept->sessions->change('DELETE FROM push_devices');
        $kept->sessions->change(
            'INSERT INTO push_devices (session_hash, user_id, device_id, provider, expires_at) '
            . "SELECT token_hash, user_id, token_hash, 'apns', expires_at FROM user_sessions",
        );
        $reads = new CountedSource($kept->base->readSide);
        $sessions = new SqlSessions($kept->base->transaction, $reads, 3, null);
        $devices = SignedInDevices::devicesOf($kept->base, $reads, $sessions);

        return [count($devices->listByUser('ada')), $reads->statements];
    }
}
