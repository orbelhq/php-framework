<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\CoreSettings;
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

        $url = $settings->observation->failures()?->address->url;

        self::assertSame('https://sentry.example.com/api/42/envelope/', $url);
    }

    public function testRefusesAWrongAddressAtTheStart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SENTRY_DSN is written like');

        new CoreSettings(['SENTRY_DSN' => 'somewhere'])->check();
    }
}
