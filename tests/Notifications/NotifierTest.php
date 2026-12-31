<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use LogicException;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\RoundRobin;
use Orbel\Http\Client\ServiceChoices;
use Orbel\Jobs\Listen;
use Orbel\Notifications\Channel;
use Orbel\Notifications\DeclaredChannels;
use Orbel\Notifications\NotificationJobs;
use Orbel\Notifications\Notifier;
use Orbel\Notifications\PushMessage;
use Orbel\Notifications\ScreenSender;
use Orbel\Notifications\SmsMessage;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Notifications\Bakery\AlphaPush;
use Orbel\Tests\Notifications\Bakery\AlphaSms;
use Orbel\Tests\Notifications\Bakery\BetaSms;
use Orbel\Tests\Notifications\Bakery\BreadMailNotification;
use Orbel\Tests\Notifications\Bakery\BreadPushNotification;
use Orbel\Tests\Notifications\Bakery\BreadSoldNotification;
use Orbel\Tests\Notifications\Bakery\Letter;
use Orbel\Tests\Notifications\Bakery\LetterPost;
use Orbel\Tests\Observability\Reader;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class NotifierTest extends TestCase
{
    private const string SMS = 'toSms';

    #[Override]
    protected function setUp(): void
    {
        RoundRobin::start(new ServiceChoices(new JobCalls(), static fn(): int => 1));
    }

    public function testGivesAMessageToTheCompanyOfItsChannel(): void
    {
        $logs = Reader::ofTheLogs();
        [$sms, $post] = [new AlphaSms(), new LetterPost()];
        $notifier = new Notifier(DeclaredChannels::in(static function (): void {
            Channel::sms(AlphaSms::class);
            Channel::add('toLetter', LetterPost::class);
        }), static fn(string $class): object => $class === AlphaSms::class ? $sms : $post, null);

        $notifier->sending(self::job(self::SMS))($message = new SmsMessage('+22801', 'Hello'));
        $notifier->sending(self::job('toLetter'))($letter = new Letter('Bakery street'));

        self::assertSame([[$message], [$letter]], [$sms->sent, $post->sent]);
        self::assertSame(['notification.sent', 'notification.sent'], array_column($logs->lines(), 'event.name'));
    }

    public function testSkipsAMessageToNobody(): void
    {
        $logs = Reader::ofTheLogs();
        $sms = new AlphaSms();
        $notifier = self::carrying($sms);

        $notifier->sending(self::job(self::SMS))(new SmsMessage(null, 'Hello'));

        self::assertSame([], $sms->sent);
        self::assertSame(['notification.skipped'], array_column($logs->lines(), 'event.name'));
    }

    public function testChoosesTheLineOfThePhoneNumber(): void
    {
        [$ivory, $others] = [new AlphaSms(), new BetaSms()];
        $notifier = new Notifier(DeclaredChannels::in(static function (): void {
            Channel::sms(AlphaSms::class)->forPrefix('+225');
            Channel::sms(BetaSms::class);
        }), static fn(string $class): object => $class === AlphaSms::class ? $ivory : $others, null);
        $send = $notifier->sending(self::job(self::SMS));

        array_map($send, [new SmsMessage('+22501', 'One'), new SmsMessage('+22801', 'Two')]);

        self::assertSame(['One', 'Two'], array_column([...$ivory->sent, ...$others->sent], 'text'));
        self::assertCount(1, $ivory->sent);
    }

    public function testSharesTheMessagesAsTheLineSays(): void
    {
        RoundRobin::start(new ServiceChoices(new JobCalls(), static fn(): int => 2));
        [$alpha, $beta] = [new AlphaSms(), new BetaSms()];
        $notifier = new Notifier(DeclaredChannels::in(
            static fn(): Channel => Channel::sms(AlphaSms::class, BetaSms::class)->failover(),
        ), static fn(string $class): object => $class === AlphaSms::class ? $alpha : $beta, null);

        $notifier->sending(self::job(self::SMS))(new SmsMessage('+22801', 'Hello'));

        self::assertSame([1, 0], [count($alpha->sent), count($beta->sent)]);
    }

    public function testKeepsTheCompanyOfEachPerson(): void
    {
        [$alpha, $beta] = [new AlphaSms(), new BetaSms()];
        $notifier = new Notifier(DeclaredChannels::in(
            static fn(): Channel => Channel::sms(AlphaSms::class, BetaSms::class)->sticky(),
        ), static fn(string $class): object => $class === AlphaSms::class ? $alpha : $beta, null);
        $people = array_map(static fn(int $number): string => "+2280{$number}", range(10, 29));

        foreach ($people as $person) {
            array_map($notifier->sending(self::job(self::SMS)), array_fill(0, 2, new SmsMessage($person, 'Hello')));
        }

        $persons = static fn(SmsMessage $sms): string => (string) $sms->to;
        [$ofAlpha, $ofBeta] = [array_map($persons, $alpha->sent), array_map($persons, $beta->sent)];
        self::assertNotContains([], [$ofAlpha, $ofBeta]);
        self::assertSame([], array_intersect($ofAlpha, $ofBeta));
    }

    /** The phone number changed since then, so another line is for it now (B29, B37). */
    public function testKeepsTheCompanyOfAnEarlierTryThatFollowedAnotherLine(): void
    {
        $choices = new ServiceChoices(new JobCalls(), static fn(): int => 1);
        RoundRobin::start($choices);
        [$ivory, $others] = [new AlphaSms(), new BetaSms()];
        $notifier = new Notifier(DeclaredChannels::in(static function (): void {
            Channel::sms(AlphaSms::class)->forPrefix('+225');
            Channel::sms(BetaSms::class);
        }), static fn(string $class): object => $class === AlphaSms::class ? $ivory : $others, null);
        $send = $notifier->sending(self::job(self::SMS));

        $choices->during(
            [1 => BetaSms::class],
            static function (): void {},
            static fn() => $send(new SmsMessage('+22501', 'Hello')),
        );

        self::assertSame([0, 1], [count($ivory->sent), count($others->sent)]);
    }

    public function testStopsTheStartWhenACompanyHasNoSetting(): void
    {
        $channels = DeclaredChannels::in(static fn(): Channel => Channel::sms(AlphaSms::class));

        $this->expectExceptionObject(new LogicException('ALPHA_SMS_URL is missing.'));

        new Notifier($channels, static fn(): never => throw new LogicException('ALPHA_SMS_URL is missing.'), null);
    }

    public function testGivesThePushesToTheirOwnSender(): void
    {
        $channels = DeclaredChannels::in(static fn(): Channel => Channel::push(AlphaPush::class));
        $notifier = new Notifier($channels, self::builds(...), null, new ScreenSender());

        $this->expectOutputString("to: ada\ntitle: Bread\ntext: It is warm.\n");

        $notifier->sending(self::job('toPush'))(new PushMessage('ada', 'Bread', 'It is warm.'));
    }

    public function testShowsAMessageOfTheCoreThatNoCompanyCarries(): void
    {
        $notifier = new Notifier(new DeclaredChannels(), self::builds(...), new ScreenSender());

        $this->expectOutputString("to: +22801\ntext: Hello\n");

        $notifier->sending(self::job(self::SMS))(new SmsMessage('+22801', 'Hello'));
    }

    #[TestWith(['toEmail', 'Give your mail server in EMAIL_URL'], 'an e-mail')]
    #[TestWith(['toSms', 'Channels.php: Channel::sms(OrangeSms::class);'], 'an SMS')]
    #[TestWith(['toPush', 'Channels.php: Channel::push(FirebasePush::class);'], 'a push')]
    #[TestWith(['toLetter', "Channels.php: Channel::add('toLetter', …);"], 'a channel that the project adds')]
    public function testSaysWhereToWriteTheCompanyThatIsMissing(string $method, string $sentence): void
    {
        $notifier = new Notifier(new DeclaredChannels(), self::builds(...), null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        $notifier->sending(self::job($method));
    }

    public function testRefusesAnUnknownChannelOnTheMachineOfADeveloperToo(): void
    {
        $notifier = new Notifier(new DeclaredChannels(), self::builds(...), new ScreenSender());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('BreadSoldNotification has toLetter, and no company carries it.');

        $notifier->sending(self::job('toLetter'));
    }

    public function testRefusesACompanyThatReceivesAnotherMessage(): void
    {
        $channels = DeclaredChannels::in(static fn(): Channel => Channel::add('toLetter', AlphaSms::class));
        $notifier = new Notifier($channels, self::builds(...), null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('AlphaSms::send() does not receive it (B31).');

        $notifier->sending(self::job('toLetter'));
    }

    private static function carrying(AlphaSms $sms): Notifier
    {
        $channels = DeclaredChannels::in(static fn(): Channel => Channel::sms(AlphaSms::class));

        return new Notifier($channels, static fn(): object => $sms, null);
    }

    /** @param class-string $class */
    private static function builds(string $class): object
    {
        return new $class();
    }

    private static function job(string $method): Listen
    {
        $jobs = NotificationJobs::of(Declared::by(
            static function (): void {
                Listen::to('BreadSold', BreadSoldNotification::class);
                Listen::to('BreadSold', BreadMailNotification::class);
                Listen::to('BreadSold', BreadPushNotification::class);
            },
        ));
        $job = array_find($jobs, static fn(Listen $one): bool => $one->method === $method);
        self::assertNotNull($job);

        return $job;
    }
}
