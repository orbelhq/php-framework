<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use LogicException;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** A fake stays until the end of its process. */
#[RunTestsInSeparateProcesses]
final class FakeClientTest extends TestCase
{
    private const string URL = 'https://api.example.com/charges';

    public function testGivesTheAnswerOfTheTest(): void
    {
        Http::fake(201, ['id' => 'ch_1'], ['X-Request-Id' => '7']);

        $response = Http::post(self::URL, ['amount' => 20]);

        self::assertSame([201, ['id' => 'ch_1']], [$response->status, $response->json()]);
        self::assertSame('7', $response->header('X-Request-Id'));
    }

    public function testGivesATextAsItIs(): void
    {
        Http::fake(body: 'id;7');

        self::assertSame('id;7', Http::get(self::URL)->body);
    }

    public function testShowsWhatLeft(): void
    {
        Http::fake();

        Http::withToken('sk_1')->withQuery(['page' => 2])->get(self::URL);
        Http::withForm(['to' => 'ada'])->post(self::URL);

        $first = array_first(Http::sent());
        $second = array_last(Http::sent());
        self::assertSame(['GET', self::URL . '?page=2'], [$first?->method, $first?->url]);
        self::assertSame('Bearer sk_1', $first?->header('Authorization'));
        self::assertSame(['POST', ['to' => 'ada']], [$second?->method, $second?->form]);
    }

    public function testForgetsTheCallsOfTheFakeBefore(): void
    {
        Http::fake();
        Http::get(self::URL);

        Http::fake();

        self::assertSame([], Http::sent());
    }

    /** @param class-string<ServiceFailed|ServiceUnavailable> $error */
    #[TestDox('Throws the same error as a real service that answers $status')]
    #[TestWith([500, ServiceFailed::class])]
    #[TestWith([503, ServiceUnavailable::class])]
    public function testThrowsTheErrorOfARealService(int $status, string $error): void
    {
        Http::fake($status);

        self::assertInstanceOf($error, Answers::failureOf(static fn(): mixed => Http::get(self::URL)));
        self::assertCount(1, Http::sent());
    }

    public function testStaysWhenTheApplicationStarts(): void
    {
        Http::fake(204);

        Http::start(Service::client());

        self::assertSame(204, Http::get(Service::url())->status);
    }

    public function testRefusesAnAddressThatNoServiceHas(): void
    {
        Http::fake();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The address of a service is written like');

        Http::get('orders');
    }

    public function testRefusesACallWithoutAFake(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('In a test, write Http::fake() first (B4).');

        Http::get(self::URL);
    }

    public function testShowsNothingWithoutAFake(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Write Http::fake() first');

        Http::sent();
    }
}
