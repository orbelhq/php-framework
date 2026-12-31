<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Export;

use InvalidArgumentException;
use Orbel\Observability\Export\SentryAddress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SentryAddressTest extends TestCase
{
    #[TestWith(['https://k1@sentry.example.com/42', 'https://sentry.example.com/api/42/envelope/'], 'at the root')]
    #[TestWith(['https://k1@example.com/errors/42', 'https://example.com/errors/api/42/envelope/'], 'in a folder')]
    #[TestWith(['http://k1@10.0.0.7:8000/42/', 'http://10.0.0.7:8000/api/42/envelope/'], 'with a port')]
    #[TestWith(['https://k1:old@sentry.example.com/42?a=b#c', 'https://sentry.example.com/api/42/envelope/'], 'old')]
    public function testFindsWhereTheFailuresGo(string $given, string $expected): void
    {
        $address = SentryAddress::of($given);

        self::assertSame($expected, $address->url);
        self::assertSame(['X-Sentry-Auth' => 'Sentry sentry_version=7, sentry_key=k1'], $address->headers());
    }

    #[TestWith(['somewhere'], 'no address')]
    #[TestWith(['https://sentry.example.com/42'], 'no key')]
    #[TestWith(['https://k1@sentry.example.com/'], 'no project')]
    public function testRefusesAnAddressThatSentryDoesNotGive(string $given): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SENTRY_DSN is written like https://key@sentry.example.com/42.');

        SentryAddress::of($given);
    }
}
