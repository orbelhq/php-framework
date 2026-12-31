<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Push;

use LogicException;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceChoices;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Jobs\Execution\JobInterrupted;
use Orbel\Jobs\Execution\JobTimedOut;
use Orbel\Notifications\Push\PushCompanies;
use Orbel\Notifications\Push\PushSender;
use Orbel\Notifications\PushAddress;
use Orbel\Notifications\PushMessage;
use Orbel\Notifications\SmsMessage;
use Orbel\Notifications\UnknownDevice;
use Orbel\Tests\Notifications\Bakery\AlphaPush;
use Orbel\Tests\Notifications\Bakery\BetaPush;
use Orbel\Tests\Notifications\KeptDevices;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class PushSenderTest extends TestCase
{
    /** @var array<string> what the job in progress keeps */
    private array $kept = [];

    public function testSendsToEachDeviceByItsCompany(): void
    {
        $logs = Reader::ofTheLogs();
        [$alpha, $beta] = [new AlphaPush(), new BetaPush()];
        $devices = new KeptDevices([new PushAddress('phone', 'alpha'), new PushAddress('tablet', 'beta')]);

        $this->send($devices, $alpha, $beta);

        self::assertEquals([new PushMessage('phone', 'Bread', 'It is warm.')], $alpha->sent);
        self::assertEquals([new PushMessage('tablet', 'Bread', 'It is warm.')], $beta->sent);
        self::assertSame(['notification.sent'], self::events($logs));
    }

    public function testSkipsAPersonWithoutADevice(): void
    {
        $logs = Reader::ofTheLogs();

        $this->send(new KeptDevices([]), new AlphaPush());

        self::assertSame(['notification.skipped'], self::events($logs));
    }

    public function testNeedsNoCompanyNameWhenThereIsOneCompany(): void
    {
        $alpha = new AlphaPush();

        $this->send(new KeptDevices([new PushAddress('phone')]), $alpha);

        self::assertSame(['phone'], array_column($alpha->sent, 'to'));
    }

    public function testTriesAgainOnlyTheDevicesThatFailed(): void
    {
        $alpha = new AlphaPush(['phone' => new RuntimeException('cut')]);
        $devices = self::phoneAndTablet();

        self::assertSame('cut', $this->failureOf($devices, $alpha)?->getMessage());
        $alpha->repair();
        $this->send($devices, $alpha);

        self::assertSame(['phone', 'tablet', 'phone'], array_column($alpha->sent, 'to'));
    }

    #[DataProvider('refusalsOfAnUnknownDevice')]
    public function testForgetsADeviceThatTheCompanyDoesNotKnow(Throwable $refusal): void
    {
        $alpha = new AlphaPush(['phone' => $refusal]);
        $devices = self::phoneAndTablet();

        $this->send($devices, $alpha);

        self::assertSame(['tablet'], array_column($devices->devices, 'deviceId'));
        self::assertSame(['phone', 'tablet'], array_column($alpha->sent, 'to'));
    }

    /** @return iterable<string, array{Throwable}> */
    public static function refusalsOfAnUnknownDevice(): iterable
    {
        yield 'the provider says it' => [new UnknownDevice()];
        yield 'the company answers 410' => [new ServiceFailed('', new HttpResponse(410))];
    }

    public function testServesTheOtherDevicesWhenOneCannotBeForgotten(): void
    {
        $alpha = new AlphaPush(['stuck' => new UnknownDevice()]);
        $devices = new KeptDevices([new PushAddress('stuck'), new PushAddress('tablet')]);

        self::assertSame('Not forgotten.', $this->failureOf($devices, $alpha)?->getMessage());
        self::assertSame(['stuck', 'tablet'], array_column($alpha->sent, 'to'));
    }

    public function testSaysThatNobodyReceivedThePushWhenNoDeviceIsLeft(): void
    {
        $logs = Reader::ofTheLogs();

        $this->send(new KeptDevices([new PushAddress('phone')]), new AlphaPush(['phone' => new UnknownDevice()]));

        self::assertSame(['notification.skipped'], self::events($logs));
    }

    #[DataProvider('refusalsOfAPush')]
    public function testKeepsADeviceAfterAnotherRefusal(Throwable $refusal): void
    {
        $devices = self::phoneAndTablet();

        self::assertSame($refusal, $this->failureOf($devices, new AlphaPush(['phone' => $refusal])));
        self::assertCount(2, $devices->devices);
    }

    /** @return iterable<string, array{Throwable}> */
    public static function refusalsOfAPush(): iterable
    {
        yield 'a wrong push' => [new ServiceFailed('', new HttpResponse(400))];
        yield 'not found' => [new ServiceFailed('', new HttpResponse(404))];
        yield 'a lost answer' => [new ServiceFailed('')];
    }

    public function testSkipsADeviceWhoseCompanyLeft(): void
    {
        $logs = Reader::ofTheLogs();
        $alpha = new AlphaPush();
        $devices = new KeptDevices([new PushAddress('secret-phone', 'gamma'), new PushAddress('tablet', 'alpha')]);

        $this->send($devices, $alpha);

        self::assertSame(['tablet'], array_column($alpha->sent, 'to'));
        self::assertCount(2, $devices->devices);
        $lines = $logs->text();
        self::assertStringContainsString('push.provider_unknown', $lines);
        self::assertStringNotContainsString('secret-phone', $lines);
    }

    public function testFailsWithTheErrorThatAnotherTryCanSolve(): void
    {
        $lost = new ServiceFailed('lost');
        $alpha = new AlphaPush(['phone' => new ServiceFailed('', new HttpResponse(400)), 'tablet' => $lost]);

        self::assertSame($lost, $this->failureOf(self::phoneAndTablet(), $alpha));
    }

    #[DataProvider('interruptions')]
    public function testCallsNoOtherDeviceOnceTheJobMustStop(Throwable $interruption): void
    {
        $alpha = new AlphaPush(['phone' => $interruption]);

        self::assertSame($interruption, $this->failureOf(self::phoneAndTablet(), $alpha));
        self::assertSame(['phone'], array_column($alpha->sent, 'to'));
    }

    /** @return iterable<string, array{Throwable}> */
    public static function interruptions(): iterable
    {
        yield 'the worker stops' => [new JobInterrupted()];
        yield 'the time is over' => [new JobTimedOut()];
    }

    public function testRefusesAnotherMessage(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A push is a PushMessage (B27).');

        self::sender(new KeptDevices([]), self::choices(), [new AlphaPush()])->send(new SmsMessage('ada', 'Hi'), 'ada');
    }

    private function failureOf(KeptDevices $devices, AlphaPush $company): ?Throwable
    {
        try {
            $this->send($devices, $company);
        } catch (Throwable $error) {
            return $error;
        }

        return null;
    }

    /** One try of the same job. */
    private function send(KeptDevices $devices, AlphaPush|BetaPush ...$companies): void
    {
        $choices = self::choices();
        $sender = self::sender($devices, $choices, array_values($companies));
        $keep = function (array $services): void {
            $this->kept = array_filter($services, is_string(...));
        };

        $choices->during(
            $this->kept,
            $keep,
            static fn() => $sender->send(new PushMessage('ada', 'Bread', 'It is warm.'), 'ada'),
        );
    }

    /** @param list<AlphaPush|BetaPush> $companies */
    private static function sender(KeptDevices $devices, ServiceChoices $choices, array $companies): PushSender
    {
        $classes = array_map(static fn(AlphaPush|BetaPush $one): string => $one::class, $companies);
        self::assertNotEmpty($classes);
        $names = PushCompanies::of($classes);

        return new PushSender(
            $names,
            array_combine(array_keys($names->byName), $companies),
            $devices,
            $devices,
            $choices,
        );
    }

    private static function choices(): ServiceChoices
    {
        return new ServiceChoices(new JobCalls(), static fn(): int => 1);
    }

    private static function phoneAndTablet(): KeptDevices
    {
        return new KeptDevices([new PushAddress('phone', 'alpha'), new PushAddress('tablet', 'alpha')]);
    }

    /** @return array<mixed> */
    private static function events(Reader $logs): array
    {
        return array_column($logs->lines(), 'event.name');
    }
}
