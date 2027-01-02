<?php

declare(strict_types=1);

namespace Orbel\Composition;

use InvalidArgumentException;
use LogicException;
use Orbel\Config\CoreSettings;
use Orbel\Http\Client\Breaker;
use Orbel\Http\Client\CallMetrics;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\CallTrace;
use Orbel\Http\Client\ExportSender;
use Orbel\Http\Client\HttpClient;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceAddress;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Observability\Export\FailureExport;
use Orbel\Observability\Export\TraceExport;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Tracing\Tracer;

/**
 * What a project sends to the services that observe it.
 *
 * @internal
 */
final readonly class ProjectExports
{
    public ExportSender $sender;

    public Tracer $tracer;

    /** @var list<FailureExport|TraceExport> */
    private array $exports;

    public function __construct(private CoreSettings $settings, Metrics $metrics)
    {
        $traces = $settings->observation->traces();
        $this->tracer = new Tracer($traces);
        $this->exports = array_values(array_filter([$settings->observation->failures(), $traces]));
        $this->sender = new ExportSender($this->exports, new HttpRequest(new HttpClient(
            $settings->allowedPrivateHosts(),
            static fn(): bool => false,
            new CallTrace(new Tracer()),
            new CallTime(),
            new JobCalls(),
            new Breaker(),
            new CallMetrics($metrics),
        )));
    }

    /** At the start, a service that is not there yet stops nothing (O25). */
    public function refusePrivateAddress(): void
    {
        foreach ($this->exports as $export) {
            try {
                ServiceAddress::of($export->url, $this->settings->allowedPrivateHosts())->lookUp();
            } catch (ServiceUnavailable) {
                continue;
            } catch (LogicException $error) {
                throw self::refusal($export->setting, $error);
            }
        }
    }

    private static function refusal(string $setting, LogicException $error): InvalidArgumentException
    {
        return new InvalidArgumentException(
            "{$setting} is wrong. Write an address with https. If it is a service of your network, "
            . 'write its machine:port in ALLOWED_PRIVATE_HOSTS (P16).',
            previous: $error,
        );
    }
}
