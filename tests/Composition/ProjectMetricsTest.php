<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use Orbel\Clock\SystemClock;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Composition\ProjectDatabases;
use Orbel\Composition\ProjectMetrics;
use Orbel\Composition\Substitutes;
use Orbel\Config\CoreSettings;
use Orbel\Http\Client\Breaker;
use Orbel\Http\Client\ServiceNames;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use Override;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ProjectMetricsTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    #[TestDox('Shows "$line" before the first time')]
    #[TestWith(['events_total{event="OrderNoteAdded"} 0'])]
    #[TestWith(['events_pending 0'])]
    #[TestWith(['log_dropped_total{level="error"} 0'])]
    #[TestWith(['http_server_step_duration_seconds_count{http_route="/v1/orders",step="action"} 0'])]
    public function testShowsZeroBeforeTheFirstTime(string $line): void
    {
        self::assertStringContainsString("{$line}\n", self::ask('jobs')->content);
    }

    public function testShowsThatNoJobWaitsWhenAProjectHasNone(): void
    {
        self::assertStringContainsString("events_pending 0\n", self::ask('request-order')->content);
    }

    #[TestDox('Shows "$line" before the first statement')]
    #[TestWith(['bucket{le="+Inf"} 0'])]
    #[TestWith(['count 0'])]
    #[TestWith(['sum 0'])]
    public function testShowsZeroBeforeTheFirstStatement(string $line): void
    {
        $text = self::ask('request-order')->content;

        self::assertStringContainsString("db_client_connection_wait_time_seconds_{$line}\n", $text);
    }

    public function testKeepsNoConnection(): void
    {
        $text = self::ask('jobs')->content;

        self::assertStringContainsString("{db_client_connection_state=\"idle\"} 0\n", $text);
        self::assertStringContainsString("{db_client_connection_state=\"used\"} 0\n", $text);
    }

    public function testAnswersAtOneAddressOnly(): void
    {
        self::assertSame(404, self::ask('jobs', '/v1/orders')->status);
    }

    #[TestWith(['process_resident_memory_bytes'])]
    #[TestWith(['http_client_breaker_open{server_address="shop.example",server_port="443"} 0'])]
    public function testShowsTheProgramAndTheServicesThatItCalls(string $line): void
    {
        $metrics = self::project('request-order');
        new ServiceNames()->keep('shop.example:443');
        new Breaker()->noteAnswer('shop.example:443');

        $page = $metrics->answer(new Request('GET', '/metrics', [], IncomingBody::of('')));

        self::assertStringContainsString($line, $page->content);
    }

    public function testShowsTheJobsOfTheWorker(): void
    {
        $page = self::project('jobs')->ofTheWorker([posix_getpid()]);

        self::assertStringContainsString("events_pending 0\n", $page->text());
    }

    private static function ask(string $witness, string $path = '/metrics'): OutgoingResponse
    {
        $request = new Request('GET', $path, [], IncomingBody::of(''));

        return self::project($witness)->answer($request);
    }

    private static function project(string $witness): ProjectMetrics
    {
        $base = TestDatabase::empty('sqlite:');
        new WitnessSite($witness, $base);
        apcu_clear_cache();
        $settings = new CoreSettings(['DATABASE_URL' => $base->address]);
        $project = new ProjectFolder(__DIR__ . "/../Witness/{$witness}");
        $needs = new ProjectNeeds($settings, $project);
        $real = Substitutes::none(new SystemClock());
        $databases = new ProjectDatabases($settings, $project, $needs, $real, new Tracer());

        return new ProjectMetrics($needs, $databases);
    }
}
