<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Endpoint;

use Orbel\Tests\Http\Server\CheckpointSite;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\TestCase;

final class GuardsTest extends TestCase
{
    public function testStopAtTheFirstRefusalBeforeTheBodyIsRead(): void
    {
        $site = new CheckpointSite();
        $logs = Reader::ofTheLogs();

        $response = $site->post('/v1/refused-checkpoints', '{"outcome":');

        self::assertSame([403, 'forbidden'], [$response->status, $response->errorCode]);
        self::assertSame(
            [
                'OuterMiddleware before', 'InnerMiddleware before', 'RefusingGuard',
                'InnerMiddleware after 403', 'OuterMiddleware after 403',
            ],
            array_column($logs->lines(), 'checkpoint'),
        );
    }

    public function testRefuseBeforeTheFormOfTheAnswerIsChecked(): void
    {
        $response = new CheckpointSite()->post('/v1/refused-checkpoints', headers: ['accept' => 'text/html']);

        self::assertSame(403, $response->status);
    }

    public function testSayARefusalInTheLogs(): void
    {
        $site = new CheckpointSite();
        $logs = Reader::ofTheLogs();

        $site->post('/v1/refused-checkpoints');

        $isRefusal = static fn(array $line): bool => ($line['event.name'] ?? '') === 'authz_fail';
        $refusals = array_values(array_filter($logs->lines(), $isRefusal));
        self::assertSame(
            [['warn', 'ada', '203.0.113.7', '/v1/refused-checkpoints']],
            array_map(static fn(array $line): array => [
                $line['level'] ?? '',
                $line['user.id'] ?? '',
                $line['client.address'] ?? '',
                $line['http.route'] ?? '',
            ], $refusals),
        );
    }
}
