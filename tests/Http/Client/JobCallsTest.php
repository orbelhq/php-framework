<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceFailed;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class JobCallsTest extends TestCase
{
    public function testGivesTheSameNumbersAtEachTry(): void
    {
        $calls = new JobCalls();
        $services = ['pay:443', 'pay:443', 'post:443'];

        $first = self::keys($calls, 'job', $services);

        self::assertSame($first, self::keys($calls, 'job', $services));
        self::assertCount(3, array_unique($first));
    }

    public function testCountsTheCallsToEachService(): void
    {
        $calls = new JobCalls();

        $alone = self::keys($calls, 'job', ['post:443']);

        self::assertSame($alone, array_slice(self::keys($calls, 'job', ['pay:443', 'post:443']), 1));
    }

    public function testGivesAnotherNumberToAnotherJob(): void
    {
        $calls = new JobCalls();

        self::assertNotSame(self::keys($calls, 'job', ['pay:443']), self::keys($calls, 'other', ['pay:443']));
    }

    #[TestWith(['GET'])]
    #[TestWith(['PUT'])]
    public function testGivesNoNumberToWhatCanBeRepeated(string $method): void
    {
        $calls = new JobCalls();
        $request = self::request($method);

        self::assertSame($request, $calls->during('job', static fn() => $calls->numbered($request, 'pay:443')));
    }

    public function testKeepsTheNumberOfTheProject(): void
    {
        $calls = new JobCalls();
        $request = self::request('POST')->withHeaders(['Idempotency-Key' => 'charge-1']);

        self::assertSame($request, $calls->during('job', static fn() => $calls->numbered($request, 'pay:443')));
    }

    /** The queue tries the whole job again (B23). */
    public function testCallsOnceInAJob(): void
    {
        $answers = new Answers('503');
        $jobCalls = new JobCalls();
        $request = Service::requestDuring(new CallTime(), $jobCalls);
        $call = static fn(): HttpResponse => $jobCalls->during('job', static fn() => $request->get($answers->url));

        Answers::failureOf($call);

        self::assertSame(1, $answers->count());
    }

    public function testGivesANumberToAPostOfAJob(): void
    {
        $jobCalls = new JobCalls();
        $request = Service::requestDuring(new CallTime(), $jobCalls);

        $response = $jobCalls->during('job', static fn(): HttpResponse => $request->post(Service::url()));

        $number = Service::headers($response)['idempotency-key'] ?? '';
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $number);
    }

    public function testGivesTheSameNumberToAnEmailAtEachTry(): void
    {
        $calls = new JobCalls();
        $send = static fn(): string => $calls->during('job', static fn(): string => $calls->number('mail:465'));

        self::assertSame($send(), $send());
    }

    public function testCountsACallThatThePauseOfItsServiceStops(): void
    {
        $answers = new Answers('500');
        $jobCalls = new JobCalls();
        $request = Service::requestDuring(new CallTime(), $jobCalls);
        $paused = static fn(): mixed => Answers::failureOf(static fn(): HttpResponse => $request->post($answers->url));
        array_map($paused, range(1, 5));

        $number = $jobCalls->during('job', static function () use ($jobCalls, $paused): string {
            $paused();

            return $jobCalls->numbered(self::request('POST'), Service::address())->header('Idempotency-Key');
        });

        $both = self::keys($jobCalls, 'job', [Service::address(), Service::address()]);
        self::assertSame($number, array_last($both));
    }

    public function testGivesTheirOwnNumbersToTheCallsOfAPart(): void
    {
        $calls = new JobCalls();
        $number = static fn(): string => $calls->numbered(self::request('POST'), 'sms:443')->header('Idempotency-Key');
        $both = $calls->during('job', static fn(): array => [
            $calls->part('1 A', $number),
            $calls->part('1 B', $number),
        ]);

        $alone = $calls->during('job', static fn(): string => $calls->part('1 B', $number));

        self::assertSame($alone, $both[1]);
        self::assertNotSame($both[0], $both[1]);
    }

    public function testForgetsAJobThatFailed(): void
    {
        $calls = new JobCalls();

        Answers::failureOf(static fn(): HttpResponse => $calls->during('job', static function (): never {
            throw new ServiceFailed('cut');
        }));

        self::assertFalse($calls->isInAJob);
        self::assertSame('', $calls->numbered(self::request('POST'), 'pay:443')->header('Idempotency-Key'));
    }

    /**
     * @param list<string> $services
     * @return list<string>
     */
    private static function keys(JobCalls $calls, string $job, array $services): array
    {
        return $calls->during($job, static fn(): array => array_map(
            static fn(string $service): string
                => $calls->numbered(self::request('POST'), $service)->header('Idempotency-Key'),
            $services,
        ));
    }

    private static function request(string $method): HttpRequest
    {
        return new HttpRequest(Service::client(), $method);
    }
}
