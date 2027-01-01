<?php

declare(strict_types=1);

namespace Orbel\Config;

use Orbel\Observability\Export\FailureExport;
use Orbel\Observability\Export\SentryAddress;
use Orbel\Observability\Export\ServiceResource;
use Orbel\Observability\Export\TraceExport;
use Orbel\Observability\Logging\HiddenFields;
use Orbel\Observability\Logging\Level;
use Orbel\Observability\Logging\Logger;
use Orbel\Observability\Logging\Output;

/**
 * What the program tells about itself.
 *
 * @internal
 */
final readonly class ObservationSettings
{
    public function __construct(private SettingValues $values) {}

    public function logger(): Logger
    {
        return $this->loggerTo(Output::standard());
    }

    public function loggerTo(Output $output): Logger
    {
        $lowest = Level::lowest($this->values->text(SettingName::LogLevel, 'info'));
        $hidden = new HiddenFields($this->values->text(SettingName::LogHiddenFields));

        return new Logger($output, $this->service(), $lowest, $hidden, $this->failures());
    }

    /** @return ?FailureExport null when the failures stay in the logs */
    public function failures(): ?FailureExport
    {
        $address = $this->values->text(SettingName::SentryDsn);

        return $address === '' ? null : new FailureExport(SentryAddress::of($address));
    }

    /** @return ?TraceExport null when nobody receives the traces */
    public function traces(): ?TraceExport
    {
        $endpoint = $this->values->text(SettingName::OtlpEndpoint);

        return $endpoint === '' ? null : TraceExport::to($endpoint, $this->service());
    }

    public function service(): ServiceResource
    {
        return new ServiceResource(
            $this->values->text(SettingName::ServiceName, 'app'),
            $this->values->text(SettingName::ServiceVersion, 'dev'),
            $this->values->text(SettingName::Environment, 'production'),
        );
    }
}
