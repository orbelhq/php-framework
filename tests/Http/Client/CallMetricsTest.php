<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Tests\Observability\ProgramPage;
use PHPUnit\Framework\TestCase;

final class CallMetricsTest extends TestCase
{
    private const string COUNT = 'http_client_request_duration_seconds_count{server_address="127.0.0.1",'
        . 'http_response_status_code=';

    public function testMeasuresACallByTheHostAndTheStatus(): void
    {
        Service::request()->get(Service::url());

        self::assertStringContainsString(self::COUNT . "\"200\"} 1\n", ProgramPage::text());
    }

    public function testDoesNotNameASubscriber(): void
    {
        apcu_clear_cache();

        Service::request()->toSubscriber()->get(Service::url());

        $page = ProgramPage::text();
        self::assertStringContainsString('{server_address="_OTHER",http_response_status_code="200"} 1', $page);
        self::assertStringNotContainsString('127.0.0.1', $page);
    }

    public function testMeasuresARefusalOfTheService(): void
    {
        $request = Service::request();

        $failure = Answers::failureOf(static fn(): HttpResponse => $request->post(Service::url('/status/500')));

        self::assertInstanceOf(ServiceFailed::class, $failure);
        self::assertStringContainsString(self::COUNT . "\"500\"} 1\n", ProgramPage::text());
    }

    public function testMeasuresACallWithoutAnAnswer(): void
    {
        $closed = Service::closed();
        $request = new HttpRequest(Service::client([$closed]));

        $failure = Answers::failureOf(static fn(): HttpResponse => $request->post("http://{$closed}/"));

        self::assertInstanceOf(ServiceUnavailable::class, $failure);
        self::assertStringContainsString(self::COUNT . "\"\"} ", ProgramPage::text());
    }

    public function testMeasuresAServiceWhoseNameIsUnknown(): void
    {
        $request = new HttpRequest(Service::client([]));

        $failure = Answers::failureOf(static fn(): HttpResponse => $request->post('https://nowhere.invalid/'));

        self::assertInstanceOf(ServiceUnavailable::class, $failure);
        self::assertStringContainsString(
            'http_client_request_duration_seconds_count{server_address="nowhere.invalid",'
                . "http_response_status_code=\"\"} 1\n",
            ProgramPage::text(),
        );
    }
}
