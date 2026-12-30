<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\CoreSettings;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ObservationSettingsTest extends TestCase
{
    public function testSendsNoFailureByDefault(): void
    {
        self::assertNull(new CoreSettings([])->observation->failures());
    }

    public function testSendsTheFailuresWhereTheProjectSays(): void
    {
        $settings = new CoreSettings(['SENTRY_DSN' => 'https://k1@sentry.example.com/42']);

        $url = $settings->observation->failures()?->url;

        self::assertSame('https://sentry.example.com/api/42/envelope/', $url);
    }

    public function testSendsTheTracesWhereTheProjectSays(): void
    {
        $settings = new CoreSettings(['OTEL_EXPORTER_OTLP_ENDPOINT' => 'https://otlp.example.com:4318']);

        self::assertSame('https://otlp.example.com:4318/v1/traces', $settings->observation->traces()?->url);
        self::assertNull(new CoreSettings([])->observation->traces());
    }

    #[TestWith(['SENTRY_DSN'])]
    #[TestWith(['OTEL_EXPORTER_OTLP_ENDPOINT'])]
    public function testRefusesAWrongAddressAtTheStart(string $setting): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("{$setting} is written like");

        new CoreSettings([$setting => 'somewhere'])->check();
    }
}
