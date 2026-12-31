<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use Orbel\Files\FileContent;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpResponse;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        Http::start(Service::client());
    }

    /** @param Closure(string): HttpResponse $call */
    #[DataProvider('calls')]
    public function testCallsAService(Closure $call, string $method): void
    {
        self::assertSame($method, $call(Service::url())->json()['method'] ?? '');
    }

    /** @return iterable<string, array{Closure(string): HttpResponse, string}> */
    public static function calls(): iterable
    {
        yield 'get' => [Http::get(...), 'GET'];
        yield 'post' => [static fn(string $url): HttpResponse => Http::post($url, ['id' => 7]), 'POST'];
        yield 'put' => [static fn(string $url): HttpResponse => Http::put($url, ['id' => 7]), 'PUT'];
        yield 'patch' => [static fn(string $url): HttpResponse => Http::patch($url, ['id' => 7]), 'PATCH'];
        yield 'delete' => [Http::delete(...), 'DELETE'];
        yield 'a form' => [static fn(string $url): HttpResponse => Http::withForm(['id' => 7])->post($url), 'POST'];
        $file = new FileContent('a.csv', 'text/csv', 'id');

        yield 'a file' => [static fn(string $url): HttpResponse => Http::withFile('csv', $file)->post($url), 'POST'];
        yield 'a text' => [static fn(string $url): HttpResponse => Http::withBody('7', 'text/csv')->put($url), 'PUT'];
    }

    public function testGivesACallTheTimeAndTheRoomThatItAsks(): void
    {
        $limits = [Http::withTimeout('1 minute')->options, Http::withMaxMegabytes(5)->options];

        self::assertSame([60, 5], [$limits[0]->seconds, $limits[1]->megabytes]);
    }

    public function testAsksOnlyForTheHeaders(): void
    {
        self::assertSame(['', 'application/json'], [
            Http::head(Service::url())->body,
            Http::head(Service::url())->header('Content-Type'),
        ]);
    }

    public function testSaysWhoCallsAndWhatItWants(): void
    {
        $sent = static fn(HttpResponse $response): string => Service::headers($response)['authorization'] ?? '';

        self::assertSame('Bearer sk_1', $sent(Http::withToken('sk_1')->get(Service::url())));
        self::assertSame('Basic YTpi', $sent(Http::withBasicAuth('a', 'b')->get(Service::url())));
        self::assertSame('Own sk_1', $sent(Http::withHeaders(['Authorization' => 'Own sk_1'])->get(Service::url())));
        self::assertSame('/orders?page=2', Http::withQuery(['page' => 2])->get(Service::url())->json()['url'] ?? '');
    }
}
