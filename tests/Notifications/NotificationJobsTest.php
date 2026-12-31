<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use LogicException;
use Orbel\Jobs\Listen;
use Orbel\Notifications\NotificationJobs;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Notifications\Bakery\BreadSoldNotification;
use PHPUnit\Framework\TestCase;

final class NotificationJobsTest extends TestCase
{
    public function testGivesAJobToEachChannel(): void
    {
        $jobs = NotificationJobs::of(Declared::by(
            static fn(): Listen => Listen::to('BreadSold', BreadSoldNotification::class)->timeout('20 seconds'),
        ));

        self::assertSame(
            [
                ['BreadSoldNotification.toSms', 'Shipping.toSms', 'toSms', 20, false],
                ['BreadSoldNotification.toLetter', 'Shipping.toLetter', 'toLetter', 20, false],
            ],
            array_map(static fn(Listen $job): array => [
                $job->name, $job->domain, $job->method, $job->timeoutSeconds, $job->isInTransaction,
            ], $jobs),
        );
    }

    public function testLeavesTheOtherListenersAsTheyAre(): void
    {
        $listeners = Declared::by(static fn(): Listen => Listen::to('BreadSold', WrapBread::class));

        self::assertSame($listeners, NotificationJobs::of($listeners));
        self::assertFalse(NotificationJobs::isOne($listeners[0]));
    }

    public function testKeepsWithinForTheNotifications(): void
    {
        $listeners = Declared::by(
            static fn(): Listen => Listen::to('BreadSold', WrapBread::class)->within('1 hour'),
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('WrapBread: within() is for a notification');

        NotificationJobs::of($listeners);
    }
}
