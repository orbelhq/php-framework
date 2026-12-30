<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Routing\Route;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\Mistakes;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AppTest extends TestCase
{
    public function testCreatesAndSaysWhere(): void
    {
        $response = self::call('POST /v1/books', '{"title":"Dune"}', ['x-shelf' => '4']);

        self::assertSame(201, $response->status);
        self::assertSame('application/json', $response->headers['Content-Type'] ?? '');
        self::assertSame('"1"', $response->headers['ETag'] ?? '');
        self::assertSame('/v1/books/b%201', $response->headers['Location'] ?? '');
        self::assertStringContainsString('"title":"Dune on 4"', $response->content);
    }

    public function testShowsTheVersionInTheHeaderToo(): void
    {
        $response = self::call('GET /v1/books/b7/chapters/3');

        self::assertSame('"7"', $response->headers['ETag'] ?? '');
        self::assertStringEndsWith('"version":7}', $response->content);
    }

    public function testShowsATimeInUtcWithItsMilliseconds(): void
    {
        $response = self::call('GET /v1/books/b7/chapters/3');

        self::assertMatchesRegularExpression('/"readAt":"\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z"/', $response->content);
    }

    public function testGivesTheSecondValueOfTheAddressToTheInput(): void
    {
        $body = '{"note":"Sand","bookmark":{"chapter":5}}';
        $response = self::call('POST /v1/books/b7/chapters/3/mark', $body);

        self::assertStringContainsString('"id":"b7","title":"Sand in 3, then 5"', $response->content);
    }

    #[TestDox('Answers $expected to $request')]
    #[TestWith(['POST /v1/books/b7/chapters/3/mark', '{"chapter":4}', 'chapter: unknown_field'])]
    #[TestWith(['POST /v1/books/b7/chapters/3/mark?chapter=4', '', 'chapter: unknown_field'])]
    #[TestWith(['POST /v1/books/b7/chapters/two/mark', '', 'chapter: wrong_type'])]
    #[TestWith(['POST /v1/books', '{"title":"Dune","X-Shelf":2}', 'X-Shelf: unknown_field'])]
    #[TestWith(['POST /v1/books', '{"title":"Dune","shelf":2}', 'shelf: unknown_field'])]
    #[TestWith(['POST /v1/books?title=Dune', '{"title":"Dune"}', 'title: unknown_field'])]
    #[TestWith(['GET /v1/books/b7/chapters/two', '', 'chapter: wrong_type'])]
    #[TestWith(['GET /v1/books?limit=0', '', 'limit: out_of_range'])]
    #[TestWith(['GET /v1/books?limit=501', '', 'limit: out_of_range'])]
    #[TestWith(['GET /v1/loans?limit=101', '', 'limit: out_of_range'])]
    #[TestWith(['GET /v1/loans?limit=5&limit=6', '', 'limit: wrong_type'])]
    #[TestWith(['GET /v1/loans?page=2', '', 'page: unknown_field'])]
    #[TestWith(['DELETE /v1/books/b7', '{"force":true}', 'force: unknown_field'])]
    #[TestWith(['POST /v1/books', '{"title":"Dune","7":2}', '7: unknown_field'])]
    public function testNamesAFieldThatIsWrongOrElsewhere(string $request, string $body, string $expected): void
    {
        self::assertRefuses($expected, self::call($request, $body));
    }

    public function testNamesAWrongHeader(): void
    {
        $response = self::call('POST /v1/books', '{"title":"Dune"}', ['x-shelf' => 'top']);

        self::assertRefuses('X-Shelf: wrong_type', $response);
    }

    #[TestWith(['GET /v1/books', '20', 'old'], 'the usual size')]
    #[TestWith(['GET /v1/books?limit=500&isNew=true', '500', 'new'], 'a size and a filter')]
    #[TestWith(['GET /v1/loans?limit=100', '100', 'lent'], 'another list')]
    #[TestWith(['POST /v1/books/search', '100', 'new'], 'a search')]
    public function testShowsTheItemsOfAPage(string $request, string $id, string $title): void
    {
        $body = str_starts_with($request, 'POST') ? '{"limit":100,"isNew":true}' : '';
        $response = self::call($request, $body);

        self::assertStringStartsWith("{\"items\":[{\"id\":\"{$id}\",\"title\":\"{$title}\",", $response->content);
        self::assertSame(['Content-Type', 'RateLimit-Policy', 'RateLimit'], array_keys($response->headers));
    }

    #[TestWith(['GET /v1/books', '"z"'], 'the first page')]
    #[TestWith(['GET /v1/books?cursor=a%20b', '"a bz"'], 'the next one')]
    #[TestWith(['GET /v1/loans', 'null'], 'the last one')]
    public function testSaysWhereTheNextPageStarts(string $request, string $next): void
    {
        self::assertStringEndsWith("}],\"nextCursor\":{$next}}", self::call($request)->content);
    }

    public function testReadsAnAddressWithEncodedLetters(): void
    {
        $search = self::call('POST /v1/books/%73earch', '{"limit":100}');
        $book = self::call('GET /v1/books/b%2F7/chapters/3');

        self::assertStringStartsWith('{"items":[{"id":"100"', $search->content);
        self::assertStringStartsWith('{"id":"b/7"', $book->content);
    }

    public function testAnswersToHeadAsToGet(): void
    {
        self::assertSame(200, self::call('HEAD /v1/loans')->status);
    }

    public function testSaysHowToSignIn(): void
    {
        self::assertSame('Bearer', self::call('GET /v1/secrets')->headers['WWW-Authenticate'] ?? '');
    }

    public function testDescribesAnErrorAsRfc9457Does(): void
    {
        $response = self::call('GET /v1/books?limit=501');

        self::assertSame('application/problem+json', $response->headers['Content-Type'] ?? '');
        self::assertSame(
            '{"type":"about:blank","title":"Unprocessable Content","status":422,'
            . '"code":"invalid_input","detail":"The request is invalid.","errors":[{"field":"limit",'
            . '"code":"out_of_range","min":1,"max":500,"message":"must be between 1 and 500"}]}',
            $response->content,
        );
    }

    #[TestDox('Answers $status $errorCode to $request')]
    #[TestWith(['GET /v1/nothing', 404, 'route_not_found'])]
    #[TestWith(['GET /v1/books/', 404, 'route_not_found'])]
    #[TestWith(['GET /v1/secrets', 401, 'unauthenticated'])]
    public function testRefusesAnAddress(string $request, int $status, string $errorCode): void
    {
        $response = self::call($request);

        self::assertSame([$status, $errorCode], [$response->status, $response->errorCode]);
    }

    #[TestDox('Answers to $request that only $allowed exist')]
    #[TestWith(['GET /v1/books/search', 'POST, DELETE'])]
    #[TestWith(['PUT /v1/books', 'POST, GET, HEAD'])]
    public function testNamesTheMethodsOfAnAddress(string $request, string $allowed): void
    {
        $response = self::call($request);

        self::assertSame([405, $allowed], [$response->status, $response->headers['Allow'] ?? '']);
    }

    #[TestDox('Answers $status to a caller that accepts $accept')]
    #[TestWith(['application/json;q=0, */*', 406])]
    #[TestWith(['application/*;q=0.5', 200])]
    #[TestWith(['text/html, */*;q=0.1', 200])]
    #[TestWith(['text/html', 406])]
    public function testAnswersOnlyInJson(string $accept, int $status): void
    {
        self::assertSame($status, self::call('GET /v1/loans', headers: ['accept' => $accept])->status);
    }

    #[TestDox('Answers $status to a body announced with $length bytes')]
    #[TestWith(['1048577', 413])]
    #[TestWith(['99999999999999999999', 413])]
    #[TestWith(['16', 201])]
    public function testRefusesABodyFromItsAnnouncedSize(string $length, int $status): void
    {
        $response = self::call('POST /v1/books', '{"title":"Dune"}', ['content-length' => $length]);

        self::assertSame($status, $response->status);
    }

    public function testRefusesABodyThatIsNotOneObject(): void
    {
        $response = self::call('POST /v1/books', '{"title":');

        self::assertSame([400, 'invalid_json'], [$response->status, $response->errorCode]);
    }

    #[TestDox('Answers $status to a body announced as $type')]
    #[TestWith(['application/json; charset=utf-8', 201])]
    #[TestWith(['application/json-patch+json', 415])]
    #[TestWith(['text/plain', 415])]
    public function testReadsOnlyJson(string $type, int $status): void
    {
        $response = self::call('POST /v1/books', '{"title":"Dune"}', ['content-type' => $type]);

        self::assertSame($status, $response->status);
    }

    #[TestDox('Answers $status to a body of $bytes bytes when the limit is 1 KB')]
    #[TestWith([1_024, 201])]
    #[TestWith([1_025, 413])]
    public function testRefusesABodyThatIsLargerThanAnnounced(int $bytes, int $status): void
    {
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201)->public()->maxBody('1 KB');

        $response = new Site($route)->call('POST /v1/books', str_pad('{"title":"Dune"}', $bytes));

        self::assertSame($status, $response->status);
    }

    public function testSaysThatItRuns(): void
    {
        self::assertSame(204, self::call('GET /health/live')->status);
    }

    #[TestWith(['GET /v1/books/b7/chapters/3', '/v1/books/{bookId}/chapters/{chapter}'])]
    #[TestWith(['GET /v1/nowhere', ''])]
    #[TestWith(['GET /health/live', ''])]
    public function testNamesTheRouteAndNeverTheRealAddress(string $request, string $route): void
    {
        $site = new Site(static fn(): mixed => require __DIR__ . '/../../Routing/Library/BookRoutes.php');

        self::assertSame($route, $site->route($request));
    }

    public function testHidesAFailureFromTheCallerAndWritesItInTheLogs(): void
    {
        $reader = Reader::ofTheLogs();
        $site = new Site(static fn(): Route => Route::get('/v1/books', Mistakes::class, 'broken')->public());

        $response = $site->call('GET /v1/books');

        self::assertSame([500, 'internal'], [$response->status, $response->errorCode]);
        self::assertSame([RuntimeException::class], array_column($reader->lines(), 'exception.type'));
    }

    /** @param array<string, string> $headers */
    private static function call(string $request, string $body = '', array $headers = []): OutgoingResponse
    {
        $site = new Site(static fn(): mixed => require __DIR__ . '/../../Routing/Library/BookRoutes.php');

        return $site->call($request, $body, $headers);
    }

    private static function assertRefuses(string $expected, OutgoingResponse $response): void
    {
        $fault = str_replace(': ', '","code":"', $expected);

        self::assertSame([422, 'invalid_input'], [$response->status, $response->errorCode]);
        self::assertStringContainsString("\"errors\":[{\"field\":\"{$fault}\"", $response->content);
    }
}
