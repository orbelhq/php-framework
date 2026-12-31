<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Export;

use Orbel\Tests\Observability\Reports;
use PHPUnit\Framework\TestCase;

final class FailureExportTest extends TestCase
{
    public function testWritesAnEnvelope(): void
    {
        $export = Reports::ofNothingYet()->export;
        $export->keep('{"level":"é"}');

        $message = $export->next();

        self::assertSame('https://sentry.example.com/api/42/envelope/', $message?->url);
        self::assertSame('application/x-sentry-envelope', $message->type);
        $key = 'Sentry sentry_version=7, sentry_key=k1';
        self::assertSame(['X-Sentry-Auth' => $key], $message->headers);
        self::assertStringMatchesFormat(<<<'TEXT'
            {"event_id":"%x","sent_at":"%d-%d-%dT%d:%d:%dZ"}
            {"type":"event","length":14}
            {"level":"é"}

            TEXT, $message->body);
    }

    public function testGivesNothingWhenNothingFailed(): void
    {
        $export = Reports::ofNothingYet()->export;

        self::assertTrue($export->isEmpty());
        self::assertNull($export->next());
    }
}
