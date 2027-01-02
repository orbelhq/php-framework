<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use InvalidArgumentException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\ProjectExports;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Jobs\Worker\PlaceShare;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\Steps;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\NewProject;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Observability\SentTrace;
use Orbel\Tests\Observability\Traces;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ProjectExportsTest extends TestCase
{
    #[TestWith(['SENTRY_DSN', 'https://k1@10.0.0.7/42'], 'a private machine')]
    #[TestWith(['OTEL_EXPORTER_OTLP_ENDPOINT', 'http://otlp.example.com'], 'without https')]
    public function testNamesTheSettingOfAnAddressThatIsRefused(string $setting, string $address): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            "{$setting} is wrong. Write an address with https. If it is a service of your network, "
            . 'write its machine:port in ALLOWED_PRIVATE_HOSTS (P16).',
        );

        self::with([$setting => $address])->refusePrivateAddress();
    }

    #[DoesNotPerformAssertions]
    public function testStartsBeforeItsServiceHasAMachine(): void
    {
        self::with(['SENTRY_DSN' => 'https://k1@nowhere.invalid/42'])->refusePrivateAddress();
    }

    public function testSendsToAnAllowedAddress(): void
    {
        $host = Service::address();
        apcu_clear_cache();
        $name = bin2hex(random_bytes(8));
        $given = ['SENTRY_DSN' => "http://k1@{$host}/answers/{$name}/200/42", 'ALLOWED_PRIVATE_HOSTS' => $host];
        new CoreSettings($given)->observation->failures()?->keep('{"a":1}');
        self::with($given)->sender->send();

        self::assertSame('x', file_get_contents(sys_get_temp_dir() . "/orbel-calls-{$name}"));
    }

    public function testShowsTheCallsOfARequest(): void
    {
        [$service, $context] = [Service::address(), TraceContext::from('')];
        $settings = self::tracing(TestDatabase::empty('sqlite:'), $service);
        $root = new CompositionRoot($settings, new ProjectFolder(NewProject::thatCalls($service)));
        $app = $root->app(Steps::ofAStart());
        apcu_clear_cache();
        $root->exports->tracer->begin($context);

        $app->handle(new Request('POST', '/v1/silences', [], IncomingBody::of('')), Steps::ofARequest());

        $root->exports->tracer->end(new Span($context, 'request', SpanKind::Server, 0, 1));
        self::assertSame(['request', 'GET'], self::sentBy($settings)->names());
    }

    public function testShowsTheStatementsOfAJob(): void
    {
        Reader::ofTheLogs();
        $base = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('jobs', $base);
        $order = json_decode($site->call('POST /v1/orders', '{}')->content, associative: true);
        $id = is_array($order) && is_string($order['id'] ?? null) ? $order['id'] : self::fail('No order.');
        $site->call("POST /v1/orders/{$id}/notes", '{"text":"first"}');
        $settings = self::tracing($base, '10.0.0.7:80');
        $root = new CompositionRoot($settings, new ProjectFolder(dirname(__DIR__) . '/Witness/jobs'));
        apcu_clear_cache();

        $root->workerSharing(new PlaceShare(Workshop::folder(), 2))->workOnce(Workshop::heartbeat());

        self::assertContains('COMMIT', self::sentBy($settings)->names());
    }

    private static function tracing(TestDatabase $base, string $service): CoreSettings
    {
        return new CoreSettings([
            'DATABASE_URL' => $base->address,
            'TRUSTED_PROXIES' => 'none',
            'OTEL_EXPORTER_OTLP_ENDPOINT' => 'https://otlp.example.com',
            'ALLOWED_PRIVATE_HOSTS' => $service,
        ]);
    }

    private static function sentBy(CoreSettings $settings): SentTrace
    {
        return Traces::of($settings->observation->traces() ?? self::fail('Nothing is sent.'))->sent();
    }

    /** @param array<string, string> $given */
    private static function with(array $given): ProjectExports
    {
        return new ProjectExports(new CoreSettings($given), Metrics::ofTheProgram());
    }
}
