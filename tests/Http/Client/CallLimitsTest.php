<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use LogicException;
use Orbel\Http\Client\CallLimits;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\JobCalls;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CallLimitsTest extends TestCase
{
    public function testKeepsWhatACallAsks(): void
    {
        $limits = new CallLimits()->withTimeout('2 minutes')->withMaxMegabytes(50);

        self::assertSame([120, 50], [$limits->seconds, $limits->megabytes]);
    }

    /** @param Closure(HttpRequest): HttpRequest $ask */
    #[DataProvider('longCalls')]
    public function testRefusesALongCallDuringARequest(Closure $ask): void
    {
        $time = new CallTime();
        $request = $ask(Service::requestDuring($time, new JobCalls()));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('are for background work. A route gives its calls more time');

        $time->during(30, null, static fn(): HttpResponse => $request->get(Service::url()));
    }

    /** @param Closure(HttpRequest): HttpRequest $ask */
    #[DataProvider('longCalls')]
    public function testAcceptsALongCallInAJob(Closure $ask): void
    {
        [$time, $jobCalls] = [new CallTime(), new JobCalls()];
        $request = $ask(Service::requestDuring($time, $jobCalls));
        $call = static fn(): HttpResponse => $request->get(Service::url());

        $response = $jobCalls->during('job', static fn(): HttpResponse => $time->during(60, null, $call));

        self::assertSame(200, $response->status);
    }

    public function testStopsACallAfterTheTimeThatItAsks(): void
    {
        $jobCalls = new JobCalls();
        $request = Service::requestDuring(new CallTime(), $jobCalls)->withTimeout('1 second');
        $start = hrtime(true);

        Answers::failureOf(static fn(): HttpResponse => $jobCalls->during(
            'job',
            static fn(): HttpResponse => $request->get(Service::url('/slow')),
        ));

        self::assertEqualsWithDelta(1, (hrtime(true) - $start) / 1e9, 0.5);
    }

    /** @return iterable<string, array{Closure(HttpRequest): HttpRequest}> */
    public static function longCalls(): iterable
    {
        yield 'more time' => [static fn(HttpRequest $call): HttpRequest => $call->withTimeout('2 minutes')];
        yield 'more room' => [static fn(HttpRequest $call): HttpRequest => $call->withMaxMegabytes(50)];
    }

    public function testRefusesATimeThatIsNotADuration(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('Write withTimeout() as \'30 seconds\' or \'2 minutes\', not "120" (B40).');

        new CallLimits()->withTimeout('120');
    }

    public function testRefusesNoRoomAtAll(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('withMaxMegabytes() accepts 1 or more (B40).');

        new CallLimits()->withMaxMegabytes(0);
    }
}
