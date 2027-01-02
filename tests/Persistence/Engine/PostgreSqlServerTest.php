<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\PostgreSqlServer;
use Orbel\Persistence\Engine\Result;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PostgreSqlServerTest extends TestCase
{
    #[TestDox('Says "$reason" of $name')]
    #[TestWith(['PostgreSQL 16.0 on x86_64', '160000', ''])]
    #[TestWith(['PostgreSQL 15.9 on x86_64', '150009', 'it is older than PostgreSQL 16 (D11)'])]
    #[TestWith(['CockroachDB CCL v25.2.0', '160000', 'it is not PostgreSQL itself (D11)'])]
    #[TestWith(['PostgreSQL 16.0-YB-2.25.0', '160000', 'it is not PostgreSQL itself (D11)'])]
    public function testKnowsWhatTheServerIs(string $name, string $version, string $reason): void
    {
        self::assertSame($reason, PostgreSqlServer::unsupportedReason($this->answering($name, $version)));
    }

    #[TestDox('Says "$reason" when fsync is $value')]
    #[TestWith(['on', ''])]
    #[TestWith(['off', 'fsync is off, so it can lose what it said it stored (D8)'])]
    public function testKnowsWhatTheServerCanLose(string $value, string $reason): void
    {
        self::assertSame($reason, PostgreSqlServer::unsafeReason($this->answering($value)));
    }

    private function answering(string ...$values): OpenConnection
    {
        $server = self::createStub(OpenConnection::class);
        $server->method('query')->willReturnOnConsecutiveCalls(
            ...array_map(static fn(string $value): Result => new Result([[$value]], 1), array_values($values)),
        );

        return $server;
    }
}
