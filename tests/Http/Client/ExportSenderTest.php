<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\ExportSender;
use Orbel\Http\Client\FakeClient;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Observability\Export\FailureExport;
use Orbel\Observability\Export\SentryAddress;
use Orbel\Observability\Export\ServiceResource;
use Orbel\Observability\Export\TraceExport;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Observability\Reports;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ExportSenderTest extends TestCase
{
    public function testSendsAllThatWaits(): void
    {
        $export = Reports::ofNothingYet()->export;
        $service = new FakeClient(new HttpResponse(200));
        $sender = new ExportSender([$export], new HttpRequest($service));
        $export->keep('{"a":1}');
        $export->keep('{"b":2}');
        $hadWork = $sender->hasWork();

        $sender->send();

        self::assertSame([true, false], [$hadWork, $sender->hasWork()]);
        self::assertCount(2, $service->sent);
        $first = array_first($service->sent);
        self::assertSame(['POST', $export->url], [$first?->method, $first?->url]);
        self::assertSame('application/x-sentry-envelope', $first?->header('Content-Type'));
        self::assertStringContainsString('sentry_key=k1', $first->header('X-Sentry-Auth'));
        self::assertStringContainsString('{"a":1}', $first->body);
    }

    public function testSaysThatTwoSilentServicesFailBeforeItsThreadIsStopped(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        $host = $silent === false ? '' : (string) stream_socket_get_name($silent, remote: false);
        $request = new HttpRequest(Service::client([$host]));
        $logs = Reader::ofTheLogs();
        $failures = new FailureExport(SentryAddress::of("http://k1@{$host}/42"));
        $traces = TraceExport::to("http://{$host}", new ServiceResource());
        $failures->keep('{"a":1}');
        $traces->keep([new Span(TraceContext::from(''), 'GET', SpanKind::Client, 0, 5, [])]);
        $start = hrtime(true);

        new ExportSender([$failures, $traces], $request)->send();

        self::assertLessThan(10.0, (hrtime(true) - $start) / 1_000_000_000);
        self::assertSame(['sentry.failed', 'otlp.failed'], array_column($logs->lines(), 'event.name'));
    }

    #[TestWith([500], 'fails')]
    #[TestWith([400], 'refuses')]
    #[TestWith([503], 'is not there')]
    public function testLosesOnlyWhatAServiceRefused(int $status): void
    {
        $export = Reports::ofNothingYet()->export;
        $service = new FakeClient(new HttpResponse($status));
        $export->keep('{"a":1}');
        $export->keep('{"b":2}');

        new ExportSender([$export], new HttpRequest($service))->send();

        self::assertCount(1, $service->sent);
        self::assertFalse($export->isEmpty());
    }

    /** @param array<string, string> $headers */
    #[TestWith([['retry-after' => '120'], 120], 'as long as the service asks')]
    #[TestWith([[], 60], 'a minute when it says nothing')]
    #[TestWith([['retry-after' => '900000'], 3_600], 'one hour at most')]
    public function testWaitsWhenTheServiceReceivesTooMuch(array $headers, int $seconds): void
    {
        $export = Reports::ofNothingYet()->export;
        $service = new FakeClient(new HttpResponse(429, '', $headers));
        $sender = new ExportSender([$export], new HttpRequest($service));
        $export->keep('{"a":1}');
        $export->keep('{"b":2}');

        $sender->send();
        $sender->send();

        self::assertCount(1, $service->sent);
        self::assertFalse($sender->hasWork());
        self::assertSame($seconds, apcu_key_info("orbel:export-pause:{$export->url}")['ttl'] ?? 0);
    }

    public function testWaitsWhenTheNameOfTheServiceLeadsToThisMachine(): void
    {
        $logs = Reader::ofTheLogs();
        apcu_clear_cache();
        $export = new FailureExport(SentryAddress::of('https://k1@localhost/42'));
        $sender = new ExportSender([$export], Service::request());
        $export->keep('{"a":1}');
        $export->keep('{"b":2}');

        $sender->send();

        self::assertFalse($sender->hasWork());
        self::assertFalse($export->isEmpty());
        self::assertSame(['sentry.failed'], array_column($logs->lines(), 'event.name'));
    }

    public function testSaysOnceAMinuteThatAServiceReceivesNothing(): void
    {
        $logs = Reader::ofTheLogs();
        $export = Reports::ofNothingYet()->export;
        $sender = new ExportSender([$export], new HttpRequest(new FakeClient(new HttpResponse(500))));
        $export->keep('{"a":1}');
        $export->keep('{"b":2}');

        $sender->send();
        $sender->send();

        $lines = $logs->lines();
        self::assertSame(['sentry.failed'], array_column($lines, 'event.name'));
        self::assertSame(['warn', '500'], [$lines[0]['level'] ?? '', $lines[0]['error.type'] ?? '']);
    }

    public function testNeverWritesTheKeyOfAServiceInTheLogs(): void
    {
        $logs = Reader::ofTheLogs();
        $export = Reports::ofNothingYet()->export;
        $export->keep('{"a":1}');

        new ExportSender([$export], new HttpRequest(new FakeClient(new HttpResponse(500))))->send();

        $written = $logs->text();
        self::assertStringContainsString('sentry.failed', $written);
        self::assertStringNotContainsString('k1', $written);
    }

    public function testSaysItAgainAfterAMinute(): void
    {
        $export = Reports::ofNothingYet()->export;
        $export->keep('{"a":1}');

        new ExportSender([$export], new HttpRequest(new FakeClient(new HttpResponse(500))))->send();

        self::assertSame(60, apcu_key_info("orbel:export-loss:{$export->url}")['ttl'] ?? 0);
    }

    public function testLeavesASilentServiceAtTheEnd(): void
    {
        Service::client();
        $export = new FailureExport(SentryAddress::of('http://k1@' . Service::address() . '/slow/42'));
        $sender = new ExportSender([$export], Service::request());
        $export->keep('{"a":1}');
        $start = hrtime(true);

        $sender->sendTheRest();

        self::assertEqualsWithDelta(2.0, (hrtime(true) - $start) / 1_000_000_000, 0.5);
        self::assertTrue($export->isEmpty());
    }

    public function testSendsNothingWithoutAService(): void
    {
        $service = new FakeClient(new HttpResponse(200));
        $sender = new ExportSender([], new HttpRequest($service));

        $sender->send();

        self::assertFalse($sender->hasWork());
        self::assertSame([], $service->sent);
    }
}
