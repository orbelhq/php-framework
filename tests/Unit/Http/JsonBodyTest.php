<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Orbel\Http\ETag;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Http\Page;
use Orbel\Http\Paginated;
use PHPUnit\Framework\TestCase;

/**
 * The edges of a JSON body and of a page: the largest body, the deepest document, the last page.
 */
final class JsonBodyTest extends TestCase
{
    public function testABodyOfExactlyOneMegabyteIsRead(): void
    {
        $body = str_repeat('a', Json::MAX_BODY);

        self::assertSame(Json::MAX_BODY, strlen(Json::body(self::request($body))));
    }

    public function testABodyAlreadyReadIsReadAgainFromItsStart(): void
    {
        $request = self::request('{"name":"Ada"}');
        $request->getBody()->getContents();

        self::assertSame('{"name":"Ada"}', Json::body($request));
    }

    public function testADocumentNestedDeeperThan511LevelsIsRefused(): void
    {
        self::assertCount(1, Json::decode(str_repeat('[', 511) . str_repeat(']', 511)));

        $this->expectExceptionObject(new HttpException(400, 'The request body is not valid JSON.'));
        Json::decode(str_repeat('[', 512) . str_repeat(']', 512));
    }

    public function testTheLastPageCountsAStartedPage(): void
    {
        self::assertSame(1, (new Paginated([], 0, new Page()))->meta()['last_page']);
        self::assertSame(2, (new Paginated([], 21, new Page()))->meta()['last_page']);
    }

    public function testAnyTagMatchesAStarWithSpaces(): void
    {
        self::assertTrue(ETag::match(' * ', '"abc"'));
    }

    private static function request(string $body): ServerRequest
    {
        return (new ServerRequest('POST', '/'))->withBody(Stream::create($body));
    }
}
