<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use Orbel\Tests\Fixtures\JsonPath;
use PHPUnit\Framework\TestCase;

final class ResourceSchemaTest extends TestCase
{
    private const array ROW = [
        'type' => 'object',
        'required' => ['id', 'title'],
        'properties' => [
            'id' => ['type' => 'integer'],
            'title' => ['type' => 'string', 'maxLength' => 80],
            'pages' => ['type' => 'integer'],
        ],
    ];

    private const string ENVELOPE = 'content.application/json.schema.properties.data';

    public function testTheRoutesOfAResourceDescribeTheRowsTheyAnswer(): void
    {
        $paths = self::paths();

        self::assertSame(self::ROW, JsonPath::at($paths, '/books.get.responses.200.' . self::ENVELOPE . '.items'));
        self::assertSame(self::ROW, JsonPath::at($paths, '/books/{id}.get.responses.200.' . self::ENVELOPE));
        self::assertSame(self::ROW, JsonPath::at($paths, '/books.post.responses.201.' . self::ENVELOPE));
        self::assertSame(self::ROW, JsonPath::at($paths, '/books/{id}.patch.responses.200.' . self::ENVELOPE));
        self::assertNull(JsonPath::at($paths, '/books/{id}.delete.responses.204.content'));
    }

    private static function paths(): mixed
    {
        $router = new Router();
        $router->resource('books', ['title' => 'required|string|max:80', 'pages' => 'integer']);

        return new OpenApi()->document($router->routes, 'API', '1')['paths'];
    }
}
