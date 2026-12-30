<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\Retries;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RetriesTest extends TestCase
{
    private int $calls = 0;

    public function testGivesTheAnswerOfTheCallThatWorks(): void
    {
        $calls = $this->calls(new ServiceUnavailable('closed'), self::answered(502));

        $response = self::retries()->run(self::reading(), $calls);

        self::assertSame([200, 3], [$response->status, $this->calls]);
    }

    public function testStopsAfterTwoMoreCalls(): void
    {
        $closed = new ServiceUnavailable('closed');
        $calls = $this->calls($closed, $closed, $closed);

        self::assertSame($closed, Answers::failureOf(
            static fn(): HttpResponse => self::retries()->run(self::reading(), $calls),
        ));
        self::assertSame(3, $this->calls);
    }

    #[TestDox('Calls again after $status')]
    #[TestWith([429])]
    #[TestWith([502])]
    #[TestWith([503])]
    #[TestWith([504])]
    public function testCallsAgainAfterAStatusThatCanChange(int $status): void
    {
        self::retries()->run(self::reading(), $this->calls(self::answered($status)));

        self::assertSame(2, $this->calls);
    }

    #[TestDox('Does not call again after $status')]
    #[TestWith([400])]
    #[TestWith([401])]
    #[TestWith([404])]
    #[TestWith([500])]
    public function testDoesNotCallAgainAfterAnotherStatus(int $status): void
    {
        $calls = $this->calls(self::answered($status));

        Answers::failureOf(static fn(): HttpResponse => self::retries()->run(self::reading(), $calls));

        self::assertSame(1, $this->calls);
    }

    public function testDoesNotCallAgainWhenTheAnswerIsLost(): void
    {
        $calls = $this->calls(new ServiceFailed('cut'));

        Answers::failureOf(static fn(): HttpResponse => self::retries()->run(self::reading(), $calls));

        self::assertSame(1, $this->calls);
    }

    #[TestDox('Gives the last answer of a reading, whatever the first one was')]
    public function testForgetsAnUnknownReading(): void
    {
        $refusal = self::answered(404);
        $calls = $this->calls(self::answered(504), $refusal);

        self::assertSame($refusal, Answers::failureOf(
            static fn(): HttpResponse => self::retries()->run(self::reading(), $calls),
        ));
    }

    /** The first call may have been done: nobody can say that the service did nothing. */
    public function testRemembersACallWhoseEffectIsUnknown(): void
    {
        $unknown = self::answered(504);
        $closed = new ServiceUnavailable('closed');
        $calls = $this->calls($unknown, $closed, $closed);

        self::assertSame($unknown, Answers::failureOf(
            static fn(): HttpResponse => self::retries()->run(self::writing(), $calls),
        ));
    }

    #[TestDox('Keeps the unknown effect of a first call, whatever a later one refuses')]
    public function testNeverForgetsAnUnknownEffect(): void
    {
        $unknown = self::answered(502);
        $calls = $this->calls($unknown, self::answered(404));

        self::assertSame($unknown, Answers::failureOf(
            static fn(): HttpResponse => self::retries()->run(self::writing(), $calls),
        ));
        self::assertSame(2, $this->calls);
    }

    public function testStopsWhenTheServiceIsNotCalledAnyMore(): void
    {
        $retries = new Retries(static fn(): bool => true, self::in(10_000));
        $calls = $this->calls(self::answered(503));

        Answers::failureOf(static fn(): HttpResponse => $retries->run(self::reading(), $calls));

        self::assertSame(1, $this->calls);
    }

    #[TestDox('Calls $total times when $milliseconds ms are left')]
    #[TestWith([1_000, 1])]
    #[TestWith([1_900, 2])]
    public function testCallsAgainOnlyWhenASecondIsLeftForIt(int $milliseconds, int $total): void
    {
        $retries = new Retries(static fn(): bool => false, self::in($milliseconds));
        $calls = $this->calls(self::answered(503), self::answered(401));

        Answers::failureOf(static fn(): HttpResponse => $retries->run(self::reading(), $calls));

        self::assertSame($total, $this->calls);
    }

    public function testWaitsALittleBeforeItCallsAgain(): void
    {
        $start = hrtime(true);

        self::retries()->run(self::reading(), $this->calls(self::answered(503)));

        $milliseconds = (hrtime(true) - $start) / 1e6;
        self::assertGreaterThanOrEqual(50, $milliseconds);
        self::assertLessThan(1_000, $milliseconds);
    }

    #[TestDox('Waits the second that the service asks for')]
    public function testWaitsAsLongAsTheServiceAsks(): void
    {
        $start = hrtime(true);

        self::retries()->run(self::reading(), $this->calls(self::busyFor(1)));

        self::assertGreaterThanOrEqual(1_000, (hrtime(true) - $start) / 1e6);
    }

    public function testWaitsAsLongAfterASignal(): void
    {
        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, static function (): void {});
        pcntl_alarm(1);
        $start = hrtime(true);

        self::retries()->run(self::reading(), $this->calls(self::busyFor(2)));

        pcntl_signal(SIGALRM, SIG_DFL);
        self::assertGreaterThanOrEqual(2_000, (hrtime(true) - $start) / 1e6);
    }

    public function testDoesNotCallAgainWhenTheServiceAsksForMoreTimeThanIsLeft(): void
    {
        $busy = self::busyFor(9);
        $calls = $this->calls($busy);

        self::assertSame($busy, Answers::failureOf(
            static fn(): HttpResponse => self::retries()->run(self::reading(), $calls),
        ));
        self::assertSame(1, $this->calls);
    }

    public function testStopsWhenTheServiceIsClosedToAllDuringTheWait(): void
    {
        $looks = 0;
        $retries = new Retries(static function () use (&$looks): bool {
            return ++$looks > 1;
        }, self::in(10_000));
        $calls = $this->calls(self::answered(503));

        Answers::failureOf(static fn(): HttpResponse => $retries->run(self::reading(), $calls));

        self::assertSame(1, $this->calls);
    }

    private static function reading(): HttpRequest
    {
        return new HttpRequest(Service::client(), 'GET');
    }

    private static function writing(): HttpRequest
    {
        return new HttpRequest(Service::client(), 'PUT');
    }

    private static function busyFor(int $seconds): ServiceUnavailable
    {
        return new ServiceUnavailable('', new HttpResponse(503, '', ['retry-after' => (string) $seconds]));
    }

    private static function retries(): Retries
    {
        return new Retries(static fn(): bool => false, self::in(10_000));
    }

    private static function in(int $milliseconds): int
    {
        return hrtime(true) + $milliseconds * 1_000_000;
    }

    private static function answered(int $status): ServiceFailed|ServiceUnavailable
    {
        $response = new HttpResponse($status, '', []);

        return in_array($status, [401, 429, 503], true)
            ? new ServiceUnavailable('', $response)
            : new ServiceFailed('', $response);
    }

    /** @return Closure(): HttpResponse it fails in this order, then works */
    private function calls(ServiceFailed|ServiceUnavailable ...$failures): Closure
    {
        return function () use ($failures): HttpResponse {
            $failure = array_values($failures)[$this->calls++] ?? null;

            return $failure === null ? new HttpResponse(200, '', []) : throw $failure;
        };
    }
}
