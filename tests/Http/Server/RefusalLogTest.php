<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Routing\Route;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\RefuseBook;
use Orbel\Tests\Routing\Library\WeighBook;
use Orbel\Tests\Security\AccountSite;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RefusalLogTest extends TestCase
{
    public function testNamesTheWrongFieldsWithoutTheirValues(): void
    {
        $line = self::lines('{"title":777777,"shelf":"ground"}')[0] ?? [];

        self::assertSame(
            ['input_validation_fail', 'info', '203.0.113.7', '/v1/books', 'title, shelf'],
            [
                $line['event.name'] ?? '',
                $line['level'] ?? '',
                $line['client.address'] ?? '',
                $line['http.route'] ?? '',
                $line['fields'] ?? '',
            ],
        );
        self::assertStringNotContainsString('777777', implode(' ', array_filter($line, is_string(...))));
    }

    public function testHidesANameThatTheCallerInvented(): void
    {
        $line = self::lines('{"title":"Dune","tom@example.com":1}')[0] ?? [];

        self::assertSame('input_validation_fail', $line['event.name'] ?? '');
        self::assertStringNotContainsString('tom@example.com', implode(' ', array_filter($line, is_string(...))));
    }

    #[TestDox('Says that a request is not valid when it is $_dataName')]
    #[TestWith(['{"title":', '9', 'invalid_json'], 'not JSON')]
    #[TestWith(['{"title":"Dune"}', '1048577', 'too_large'], 'too large')]
    public function testSaysARequestThatNobodyCanRead(string $body, string $length, string $reason): void
    {
        $lines = self::lines($body, ['content-length' => $length]);

        self::assertSame(['input_validation_fail'], array_column($lines, 'event.name'));
        self::assertSame([$reason], array_column($lines, 'error.type'));
        self::assertSame([], array_column($lines, 'fields'));
    }

    public function testSaysNothingWhenTheRequestIsValid(): void
    {
        self::assertSame([], self::lines('{"title":"Dune"}'));
    }

    public function testLeavesTheRefusalOfTheBusinessOut(): void
    {
        $logs = Reader::ofTheLogs();
        $site = new Site(static fn(): Route => Route::post('/v1/refused-books', RefuseBook::class, 204)->public());

        self::assertSame(422, $site->call('POST /v1/refused-books')->response->status);
        self::assertSame([], $logs->lines());
    }

    public function testNamesACursorThatTheQueryCannotRead(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $token = $site->signIn('ada');
        $logs = Reader::ofTheLogs();

        self::assertSame(422, $site->call('GET /v1/sessions?cursor=nonsense', token: $token)->response->status);
        $lines = $logs->lines();
        self::assertSame(['input_validation_fail'], array_column($lines, 'event.name'));
        self::assertSame(['cursor'], array_column($lines, 'fields'));
    }

    public function testLeavesAWrongNumberOfAnActionOut(): void
    {
        $logs = Reader::ofTheLogs();
        $site = new Site(static fn(): Route => Route::post('/v1/weighings', WeighBook::class, 204)->public());

        self::assertSame(422, $site->call('POST /v1/weighings')->response->status);
        self::assertSame([], $logs->lines());
    }

    /**
     * @param array<string, string> $headers
     * @return list<array<mixed>>
     */
    private static function lines(string $body, array $headers = []): array
    {
        $logs = Reader::ofTheLogs();
        $site = new Site(static fn(): Route => Route::post('/v1/books', AddBook::class, 201)->public());
        $site->call('POST /v1/books', $body, $headers);

        return $logs->lines();
    }
}
