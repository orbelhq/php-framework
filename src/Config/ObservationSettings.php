<?php

declare(strict_types=1);

namespace Orbel\Config;

use Orbel\Observability\FailureExport;
use Orbel\Observability\HiddenFields;
use Orbel\Observability\Level;
use Orbel\Observability\Logger;
use Orbel\Observability\Output;
use Orbel\Observability\SentryAddress;
use Orbel\Observability\ServiceResource;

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
        $service = new ServiceResource(
            $this->values->text(SettingName::ServiceName, 'app'),
            $this->values->text(SettingName::ServiceVersion, 'dev'),
            $this->values->text(SettingName::Environment, 'production'),
        );
        $lowest = Level::lowest($this->values->text(SettingName::LogLevel, 'info'));
        $hidden = new HiddenFields($this->values->text(SettingName::LogHiddenFields));

        return new Logger(Output::standard(), $service, $lowest, $hidden, $this->failures());
    }

    /** @return ?FailureExport null when the failures stay in the logs */
    public function failures(): ?FailureExport
    {
        $address = $this->values->text(SettingName::SentryDsn);

        return $address === '' ? null : new FailureExport(SentryAddress::of($address));
    }
}
