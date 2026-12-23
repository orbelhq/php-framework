<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use JsonException;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Orbel\Domain\Page;
use Orbel\Domain\PageRequest;
use Orbel\Http\ETag;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use PHPUnit\Framework\TestCase;

/**
 * The edges of a JSON body and of a page: the largest body, the deepest document, the last page.
 */
final class JsonBodyTest extends TestCase
{
    public function testAnyJsonValueIsParsedWithObjectsAsArrays(): void
    {
        self::assertSame(7, Json::parse('7'));
        self::assertSame(['a' => [1]], Json::parse('{"a": [1]}'));
        $this->expectException(JsonException::class);
        Json::parse('{');
    }

    public function testABodyIsReadUpToItsLimit(): void
    {
        self::assertSame(131_072, strlen(Json::body(self::request(str_repeat('a', 131_072)))));
        self::assertSame('12345', Json::body(self::request('12345'), limit: 5));

        $this->expectExceptionObject(new HttpException(413, 'The request body is larger than 5 bytes.'));
        Json::body(self::request('123456'), limit: 5);
    }

    public function testABodyAlreadyReadIsReadAgainFromItsStart(): void
    {
        $request = self::request('{"name":"Ada"}');
        $request->getBody()->getContents();

        self::assertSame('{"name":"Ada"}', Json::body($request));
    }

    public function testABodyNestedDeeperThan32LevelsIsRefused(): void
    {
        self::assertCount(1, Json::decodeBody(self::nested(32)));

        $this->expectExceptionObject(new HttpException(400, 'The request body nests more than 32 arrays or objects.'));
        Json::decodeBody(self::nested(33));
    }

    public function testADocumentOfTheProjectMayNestDeeper(): void
    {
        self::assertCount(1, Json::decode(self::nested(33)));
    }

    private static function nested(int $levels): string
    {
        return '{"a":' . str_repeat('[', $levels - 1) . '1' . str_repeat(']', $levels - 1) . '}';
    }

    public function testJsonOfAnotherTypeThanAnArrayIsNotDecoded(): void
    {
        self::assertSame([1, 2], Json::decode('[1, 2]'));

        $this->expectExceptionObject(new JsonException('The JSON is not an object or an array.'));
        Json::decode('"Ada"');
    }

    public function testTheLastPageCountsAStartedPage(): void
    {
        self::assertSame(1, new Page([], 0, new PageRequest())->meta()['last_page']);
        self::assertSame(2, new Page([], 21, new PageRequest())->meta()['last_page']);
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
