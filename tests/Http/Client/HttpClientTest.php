<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use LogicException;
use Orbel\Http\Client\Breaker;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\HttpClient;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HttpClientTest extends TestCase
{
    private const string TRACE = '00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-00';

    #[TestDox('Says that a service that answers $status did nothing')]
    #[TestWith([401])]
    #[TestWith([402])]
    #[TestWith([403])]
    #[TestWith([429])]
    #[TestWith([503])]
    public function testSaysThatAServiceDidNothing(int $status): void
    {
        try {
            Service::request()->post(Service::url("/status/{$status}"));
            self::fail('Nothing is thrown.');
        } catch (ServiceUnavailable $error) {
            self::assertSame(Service::address() . " answered {$status}.", $error->getMessage());
            self::assertSame($status, $error->response?->status);
        }
    }

    #[TestDox('Says that a service that answers $status failed')]
    #[TestWith([302])]
    #[TestWith([400])]
    #[TestWith([404])]
    #[TestWith([409])]
    #[TestWith([422])]
    #[TestWith([500])]
    #[TestWith([502])]
    #[TestWith([504])]
    public function testSaysThatAServiceFailed(int $status): void
    {
        try {
            Service::request()->post(Service::url("/status/{$status}"));
            self::fail('Nothing is thrown.');
        } catch (ServiceFailed $error) {
            self::assertSame(Service::address() . " answered {$status}.", $error->getMessage());
            self::assertSame($status, $error->response?->status);
        }
    }

    /** @param Closure(HttpRequest, string): HttpResponse $call */
    #[TestDox('Sends $_dataName')]
    #[DataProvider('calls')]
    public function testRepeatsOnlyWhatIsSafe(Closure $call, int $calls): void
    {
        $answers = new Answers('503');

        Answers::failureOf(static fn(): HttpResponse => $call(Service::request(), $answers->url));

        self::assertSame($calls, $answers->count());
    }

    /** @return iterable<string, array{Closure(HttpRequest, string): HttpResponse, int}> */
    public static function calls(): iterable
    {
        yield 'a GET three times' => [static fn(HttpRequest $call, string $url): HttpResponse => $call->get($url), 3];
        yield 'a HEAD three times' => [static fn(HttpRequest $call, string $url): HttpResponse => $call->head($url), 3];
        yield 'a PUT three times' => [static fn(HttpRequest $call, string $url): HttpResponse => $call->put($url), 3];
        yield 'a DELETE three times'
            => [static fn(HttpRequest $call, string $url): HttpResponse => $call->delete($url), 3];
        yield 'a POST once' => [static fn(HttpRequest $call, string $url): HttpResponse => $call->post($url), 1];
        yield 'a PATCH once' => [static fn(HttpRequest $call, string $url): HttpResponse => $call->patch($url), 1];
    }

    public function testRepeatsAPostThatHasAnIdempotencyKey(): void
    {
        $answers = new Answers('503-502-201');

        $response = Service::request()->withHeaders(['Idempotency-Key' => 'k'])->post($answers->url);

        self::assertSame([201, 3], [$response->status, $answers->count()]);
    }

    public function testStopsCallingAServiceThatFailsFiveTimesInARow(): void
    {
        $answers = new Answers('500');
        $request = Service::request();
        $call = static fn(): HttpResponse => $request->get($answers->url);

        array_map(static fn(int $number): mixed => Answers::failureOf($call), range(1, 5));

        self::assertInstanceOf(ServiceUnavailable::class, Answers::failureOf($call));
        self::assertSame(5, $answers->count());
    }

    #[TestDox('Keeps calling a service that answers $status')]
    #[TestWith([302])]
    #[TestWith([404])]
    #[TestWith([429])]
    public function testKeepsCallingAServiceThatAnswers(int $status): void
    {
        $answers = new Answers((string) $status);
        $request = Service::request();

        array_map(static fn(int $number): mixed => Answers::failureOf(
            static fn(): HttpResponse => $request->post($answers->url),
        ), range(1, 6));

        self::assertSame(6, $answers->count());
    }

    public function testDoesNotBlameAServiceForARequestThatHasNoTimeLeft(): void
    {
        apcu_clear_cache();
        $time = new CallTime();
        $request = new HttpRequest(new HttpClient(
            [Service::address()],
            static fn(): bool => false,
            static fn(): string => '',
            $time,
            new Breaker(),
        ));
        $call = static fn(): HttpResponse => $request->get(Service::url());

        array_map(static fn(int $number): mixed => Answers::failureOf(
            static fn(): HttpResponse => $time->during(1, 1, $call),
        ), range(1, 5));

        self::assertSame(200, $call()->status);
    }

    public function testCountsAServiceThatDoesNotAnswerAsAFailure(): void
    {
        $closed = Service::closed();
        $request = new HttpRequest(Service::client([$closed]));
        $call = static fn(): HttpResponse => $request->post("http://{$closed}/");

        array_map(static fn(int $number): mixed => Answers::failureOf($call), range(1, 5));

        self::assertSame("{$closed} does not work. It is not called for now.", Answers::failureOf($call)->getMessage());
    }

    public function testStopsInTheMiddleOfTheRepeatedCalls(): void
    {
        $answers = new Answers('503');
        $request = Service::request();
        $post = static fn(): HttpResponse => $request->post($answers->url);
        array_map(static fn(int $number): mixed => Answers::failureOf($post), range(1, 4));

        Answers::failureOf(static fn(): HttpResponse => $request->get($answers->url));

        self::assertSame(5, $answers->count());
    }

    public function testCountsANameThatNobodyHasAsAFailure(): void
    {
        $request = Service::request();
        $call = static fn(): HttpResponse => $request->get('https://nowhere.invalid/');
        array_map(static fn(int $number): mixed => Answers::failureOf($call), range(1, 5));

        self::assertStringContainsString('is not called for now', Answers::failureOf($call)->getMessage());
    }

    public function testCountsAFailureWhoseAnswerIsTooLong(): void
    {
        $request = Service::request();
        $call = static fn(): HttpResponse => $request->post(Service::url('/status/500/bytes/1048577'));
        array_map(static fn(int $number): mixed => Answers::failureOf($call), range(1, 5));

        self::assertStringContainsString('is not called for now', Answers::failureOf($call)->getMessage());
    }

    public function testKeepsCallingAServiceWhoseAnswerIsTooLong(): void
    {
        $request = Service::request();
        $call = static fn(): HttpResponse => $request->get(Service::url('/bytes/1048577'));

        array_map(static fn(int $number): mixed => Answers::failureOf($call), range(1, 5));

        self::assertStringContainsString('more than 1 MB', Answers::failureOf($call)->getMessage());
    }

    public function testNeverFollowsARedirection(): void
    {
        $this->expectException(ServiceFailed::class);
        $this->expectExceptionMessage('answered 307.');

        Service::request()->get(Service::url('/moved'));
    }

    public function testCallsNothingDuringATransaction(): void
    {
        $request = new HttpRequest(Service::client(isInTransaction: static fn(): bool => true));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A transaction does not wait for a service.');

        $request->get(Service::url());
    }

    public function testPassesTheTraceOn(): void
    {
        $response = new HttpRequest(Service::client(trace: self::TRACE))->get(Service::url());

        self::assertSame(self::TRACE, Service::headers($response)['traceparent'] ?? '');
        self::assertArrayNotHasKey('traceparent', Service::headers(Service::request()->get(Service::url())));
    }
}
