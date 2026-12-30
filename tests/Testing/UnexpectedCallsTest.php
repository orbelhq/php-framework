<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use LogicException;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpRequest;
use Orbel\Testing\UnexpectedCalls;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UnexpectedCallsTest extends TestCase
{
    private const string REFUSAL = 'The test calls https://bank.example.com/payments, and a test calls nobody.'
        . ' Write Http::fake() first (B4).';

    public function testRefusesACall(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(self::REFUSAL);

        self::call(new UnexpectedCalls());
    }

    public function testShowsTheCallThatAnotherErrorHides(): void
    {
        $calls = new UnexpectedCalls();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(self::REFUSAL);

        $calls->failOnACallDuring(static fn() => self::callAndSaySomethingElse($calls));
    }

    public function testForgetsTheCallOfTheWorkBefore(): void
    {
        $calls = new UnexpectedCalls();

        try {
            $calls->failOnACallDuring(static fn() => self::call($calls));
        } catch (LogicException) {
            self::assertSame('done', $calls->failOnACallDuring(static fn(): string => 'done'));
        }
    }

    public function testSeesItsOwnCallsAfterAnotherProjectStarted(): void
    {
        $calls = new UnexpectedCalls();
        Http::start(new UnexpectedCalls());

        $this->expectExceptionMessage(self::REFUSAL);

        $calls->failOnACallDuring(static fn() => new ForgivingPaymentGateway()->pay('Emma'));
    }

    private static function callAndSaySomethingElse(UnexpectedCalls $calls): never
    {
        try {
            self::call($calls);
        } finally {
            throw new RuntimeException('The payment failed.');
        }
    }

    private static function call(UnexpectedCalls $calls): void
    {
        new HttpRequest($calls)->post('https://bank.example.com/payments');
    }
}
