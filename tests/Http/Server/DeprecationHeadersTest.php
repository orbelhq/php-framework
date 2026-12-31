<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\DeprecationHeaders;
use Orbel\Routing\Deprecation;
use Orbel\Routing\Route;
use Orbel\Tests\Routing\Library\BookQueries;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DeprecationHeadersTest extends TestCase
{
    public function testAnnouncesTheEndOfAnAddress(): void
    {
        self::assertSame([
            'Deprecation' => '@1768435200',
            'Sunset' => 'Tue, 30 Jun 2026 00:00:00 GMT',
            'Link' => '<https://example.com/guide>; rel="deprecation"',
        ], self::headersAfter([]));
    }

    public function testKeepsTheLinkOfAMiddleware(): void
    {
        self::assertSame(
            '</terms>; rel="license", <https://example.com/guide>; rel="deprecation"',
            self::headersAfter(['link' => '</terms>; rel="license"'])['link'] ?? '',
        );
    }

    #[TestWith(['GET /v1/books/b7/chapters/3', 200], 'an answer')]
    #[TestWith(['GET /v1/books/b7/chapters/two', 422], 'a refusal')]
    public function testAnnouncesTheEndWhateverTheRouteAnswers(string $request, int $status): void
    {
        $site = new Site(static fn(): Route => Route::get(
            '/v1/books/{bookId}/chapters/{chapter}',
            BookQueries::class,
            'getBook',
        )->public()->deprecated(since: '2026-01-15', until: '2026-06-30', guide: 'https://example.com/guide'));

        $answer = $site->call($request);

        self::assertSame([$status, '@1768435200'], [$answer->status, $answer->headers['Deprecation'] ?? '']);
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    private static function headersAfter(array $headers): array
    {
        $end = Deprecation::of('2026-01-15', '2026-06-30', 'https://example.com/guide');

        return DeprecationHeaders::addTo(new OutgoingResponse(200, headers: $headers), $end)->headers;
    }
}
