<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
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
        $response = self::retries()->run($this->calls(new ServiceUnavailable('closed'), self::answered(502)));

        self::assertSame([200, 3], [$response->status, $this->calls]);
    }

    public function testStopsAfterTwoMoreCalls(): void
    {
        $closed = new ServiceUnavailable('closed');
        $calls = $this->calls($closed, $closed, $closed);

        self::assertSame($closed, Answers::failureOf(static fn(): HttpResponse => self::retries()->run($calls)));
        self::assertSame(3, $this->calls);
    }

    #[TestDox('Calls again after $status')]
    #[TestWith([429])]
    #[TestWith([502])]
    #[TestWith([503])]
    #[TestWith([504])]
    public function testCallsAgainAfterAStatusThatCanChange(int $status): void
    {
        self::retries()->run($this->calls(self::answered($status)));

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

        Answers::failureOf(static fn(): HttpResponse => self::retries()->run($calls));

        self::assertSame(1, $this->calls);
    }

    public function testDoesNotCallAgainWhenTheAnswerIsLost(): void
    {
        $calls = $this->calls(new ServiceFailed('cut'));

        Answers::failureOf(static fn(): HttpResponse => self::retries()->run($calls));

        self::assertSame(1, $this->calls);
    }

    /** The first call may have been done: nobody can say that the service did nothing. */
    public function testRemembersACallWhoseEffectIsUnknown(): void
    {
        $unknown = self::answered(504);
        $closed = new ServiceUnavailable('closed');
        $calls = $this->calls($unknown, $closed, $closed);

        self::assertSame($unknown, Answers::failureOf(static fn(): HttpResponse => self::retries()->run($calls)));
    }

    #[TestDox('Keeps the unknown effect of a first call, whatever a later one refuses')]
    public function testNeverForgetsAnUnknownEffect(): void
    {
        $unknown = self::answered(502);
        $calls = $this->calls($unknown, self::answered(404));

        self::assertSame($unknown, Answers::failureOf(static fn(): HttpResponse => self::retries()->run($calls)));
        self::assertSame(2, $this->calls);
    }

    public function testStopsWhenTheServiceIsNotCalledAnyMore(): void
    {
        $retries = new Retries(static fn(): bool => true, self::in(10_000));
        $calls = $this->calls(self::answered(503));

        Answers::failureOf(static fn(): HttpResponse => $retries->run($calls));

        self::assertSame(1, $this->calls);
    }

    #[TestDox('Calls $total times when $milliseconds ms are left')]
    #[TestWith([1_000, 1])]
    #[TestWith([1_900, 2])]
    public function testCallsAgainOnlyWhenASecondIsLeftForIt(int $milliseconds, int $total): void
    {
        $retries = new Retries(static fn(): bool => false, self::in($milliseconds));
        $calls = $this->calls(self::answered(503), self::answered(401));

        Answers::failureOf(static fn(): HttpResponse => $retries->run($calls));

        self::assertSame($total, $this->calls);
    }

    public function testWaitsALittleBeforeItCallsAgain(): void
    {
        $start = hrtime(true);

        self::retries()->run($this->calls(self::answered(503)));

        $milliseconds = (hrtime(true) - $start) / 1e6;
        self::assertGreaterThanOrEqual(50, $milliseconds);
        self::assertLessThan(1_000, $milliseconds);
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
