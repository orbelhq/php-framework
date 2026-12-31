<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use Closure;
use LogicException;
use Orbel\Jobs\Listen;
use Orbel\Notifications\NotificationChannels;
use Orbel\Notifications\NotificationJobs;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Notifications\Bakery\AlphaSms;
use Orbel\Tests\Notifications\Bakery\BreadSoldNotification;
use Orbel\Tests\Notifications\Bakery\LetterPost;
use Orbel\Tests\Notifications\Bakery\ShortNotification;
use Orbel\Tests\Notifications\Bakery\SilentNotification;
use Orbel\Tests\Notifications\Bakery\TalkativeNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class NotificationChannelsTest extends TestCase
{
    public function testReadsTheChannelsOfANotification(): void
    {
        self::assertSame(['toSms', 'toLetter'], NotificationChannels::of(BreadSoldNotification::class));
    }

    /** @param Closure(): Listen $listener */
    #[DataProvider('unclearNotifications')]
    public function testRefusesANotificationWithoutAClearChannel(Closure $listener, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        NotificationJobs::of(Declared::by($listener));
    }

    /** @return iterable<string, array{Closure(): Listen, string}> */
    public static function unclearNotifications(): iterable
    {
        yield 'no method' => [
            static fn(): Listen => Listen::to('BreadSold', SilentNotification::class),
            'SilentNotification has no channel.',
        ];
        yield 'a method that returns no message' => [
            static fn(): Listen => Listen::to('BreadSold', TalkativeNotification::class),
            'TalkativeNotification::sentence() is public',
        ];
        yield 'a name that is not the one of a channel' => [
            static fn(): Listen => Listen::to('BreadSold', ShortNotification::class),
            'ShortNotification::sms() is public, so it is a channel: name it as toSms',
        ];
    }

    #[DoesNotPerformAssertions]
    public function testAcceptsACompanyThatReceivesTheMessage(): void
    {
        NotificationChannels::refuseAnotherMessage(BreadSoldNotification::class, 'toSms', AlphaSms::class);
    }

    public function testRefusesACompanyThatReceivesAnotherMessage(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('LetterPost::send() does not receive it (B31).');

        NotificationChannels::refuseAnotherMessage(BreadSoldNotification::class, 'toSms', LetterPost::class);
    }

    public function testRefusesACompanyThatSendsNothing(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('SilentNotification has no method send()');

        NotificationChannels::refuseAnotherMessage(BreadSoldNotification::class, 'toSms', SilentNotification::class);
    }
}
