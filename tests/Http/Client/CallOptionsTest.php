<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use LogicException;
use Orbel\Http\Client\CallOptions;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

final class CallOptionsTest extends TestCase
{
    public function testKeepsWhatACallAsks(): void
    {
        $options = new CallOptions()->withTimeout('2 minutes')->withMaxMegabytes(50);

        self::assertSame([120, 50], [$options->seconds, $options->megabytes]);
    }

    public function testReadsOnlyTheStatusOfASubscriber(): void
    {
        $response = Service::request()->toSubscriber()->post(Service::url('/bytes/2000000'));

        self::assertSame([200, ''], [$response->status, $response->body]);
    }

    public function testDoesNotWaitForTheBodyOfASubscriber(): void
    {
        $request = Service::request()->toSubscriber()->withTimeout('1 second');

        $response = $request->post(Service::url('/status/202/unfinished'));

        self::assertSame(202, $response->status);
    }

    public function testStopsCallingOnlyTheSubscriberThatFails(): void
    {
        $request = Service::request()->toSubscriber();
        $call = static fn(): HttpResponse => $request->post(Service::url('/status/500'));
        $failures = array_map(static fn(int $try): Throwable => Answers::failureOf($call), range(1, 6));

        $other = $request->post(Service::url('/status/204'));

        self::assertInstanceOf(ServiceUnavailable::class, $failures[5]);
        self::assertSame(204, $other->status);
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

        new CallOptions()->withTimeout('120');
    }

    public function testRefusesNoRoomAtAll(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('withMaxMegabytes() accepts 1 or more (B40).');

        new CallOptions()->withMaxMegabytes(0);
    }
}
