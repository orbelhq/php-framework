<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\RequestMetrics;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\Steps;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RequestMetricsTest extends TestCase
{
    private const string ROUTE = '/v1/orders/{orderId}';

    #[TestDox('Counts a request $sent under the method $shown')]
    #[TestWith(['GET', 'GET'])]
    #[TestWith(['PROPFIND', '_OTHER'])]
    public function testCountsARequestByItsMethodItsRouteAndItsStatus(string $sent, string $shown): void
    {
        $metrics = Metrics::empty();

        self::answer($metrics, $sent);

        self::assertStringContainsString(
            "http_server_request_duration_seconds_count{http_request_method=\"{$shown}\","
                . "http_route=\"/v1/orders/{orderId}\",http_response_status_code=\"200\"} 1\n",
            self::text($metrics),
        );
    }

    public function testAddsUpTheTimeOfEachStep(): void
    {
        $metrics = Metrics::empty();

        self::answer($metrics, 'GET');
        self::answer($metrics, 'GET');

        $labels = '{http_route="/v1/orders/{orderId}",step="action"}';
        $text = self::text($metrics);
        self::assertStringContainsString("http_server_step_duration_seconds_sum{$labels} 4\n", $text);
        self::assertStringContainsString("http_server_step_duration_seconds_count{$labels} 2\n", $text);
    }

    public function testShowsEachStepOfARouteBeforeItsFirstRequest(): void
    {
        $metrics = Metrics::empty();

        new RequestMetrics($metrics)->announce([self::ROUTE]);

        $shown = preg_match_all('/^http_server_step_duration_seconds_sum\{.*\} 0$/m', self::text($metrics));
        self::assertSame(count(RequestStep::cases()), $shown);
    }

    /** One second in the first step, then two in the action. */
    private static function answer(Metrics $metrics, string $method): void
    {
        $times = [0, 1_000_000_000, 3_000_000_000];
        $steps = new Steps(RequestStep::Route, static function () use (&$times): int {
            return array_shift($times) ?? 0;
        });
        $steps->nameRoute(self::ROUTE);
        $steps->enter(RequestStep::Action);
        $steps->record();
        $request = new Request($method, '/v1/orders/7', [], IncomingBody::of(''), '203.0.113.7');

        new RequestMetrics($metrics)->count($request, new OutgoingResponse(200), $steps);
    }

    private static function text(Metrics $metrics): string
    {
        return new MetricsPage($metrics, [])->text();
    }
}
