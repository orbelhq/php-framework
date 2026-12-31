<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\DirectAnswers;
use Orbel\Http\Server\Readiness;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class DirectAnswersTest extends TestCase
{
    public function testSaysThatTheServerLives(): void
    {
        self::assertSame(204, self::answers(null)->to(self::request('/health/live'))?->status);
    }

    public function testSaysThatTheServerWaitsForItsMigrations(): void
    {
        self::assertSame(503, self::answers(null)->to(self::request('/health/ready'))?->status);
    }

    public function testGivesTheDocumentation(): void
    {
        $answer = self::answers('{"openapi":"3.1.0"}')->to(self::request('/openapi.json'));

        self::assertSame([200, '{"openapi":"3.1.0"}'], [$answer?->status, $answer?->content]);
        self::assertSame('application/json', $answer->headers['Content-Type'] ?? null);
    }

    public function testKnowsNothingOfAClosedDocumentation(): void
    {
        self::assertNull(self::answers(null)->to(self::request('/openapi.json')));
    }

    public function testLeavesTheOtherAddressesToTheRoutes(): void
    {
        self::assertNull(self::answers('{}')->to(self::request('/v1/orders')));
    }

    private static function answers(?string $documentation): DirectAnswers
    {
        return new DirectAnswers(new Readiness(TestDatabase::empty('sqlite:')->check(), null), $documentation, null);
    }

    private static function request(string $path): Request
    {
        return new Request('GET', $path, [], IncomingBody::of(''));
    }
}
