<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Orbel\Codec\Json;
use Orbel\Data\Page;
use Orbel\Http\ETag;
use Orbel\Http\HttpException;
use Orbel\Http\JsonBody;
use PHPUnit\Framework\TestCase;

/**
 * The edges of a JSON body and of a page: the largest body, the deepest document, the last page.
 */
final class JsonBodyTest extends TestCase
{
    public function testABodyIsReadUpToItsLimit(): void
    {
        self::assertSame(131_072, strlen(JsonBody::body(self::request(str_repeat('a', 131_072)))));
        self::assertSame('12345', JsonBody::body(self::request('12345'), limit: 5));

        $this->expectExceptionObject(new HttpException(413, 'The request body is larger than 5 bytes.'));
        JsonBody::body(self::request('123456'), limit: 5);
    }

    public function testABodyAlreadyReadIsReadAgainFromItsStart(): void
    {
        $request = self::request('{"name":"Ada"}');
        $request->getBody()->getContents();

        self::assertSame('{"name":"Ada"}', JsonBody::body($request));
    }

    public function testABodyNestedDeeperThan32LevelsIsRefused(): void
    {
        self::assertCount(1, JsonBody::decodeBody(self::nested(32)));

        $this->expectExceptionObject(new HttpException(400, 'The request body nests more than 32 arrays or objects.'));
        JsonBody::decodeBody(self::nested(33));
    }

    private static function nested(int $levels): string
    {
        return '{"a":' . str_repeat('[', $levels - 1) . '1' . str_repeat(']', $levels - 1) . '}';
    }

    public function testAnyTagMatchesAStarWithSpaces(): void
    {
        self::assertTrue(ETag::match(' * ', '"abc"'));
    }

    private static function request(string $body): ServerRequest
    {
        return new ServerRequest('POST', '/')->withBody(Stream::create($body));
    }
}
