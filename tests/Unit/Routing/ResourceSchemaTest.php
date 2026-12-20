<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use PHPUnit\Framework\TestCase;

final class ResourceSchemaTest extends TestCase
{
    public function testTheRoutesOfAResourceDescribeTheRowsTheyAnswer(): void
    {
        $router = new Router();
        $router->resource('books', ['title' => 'required|string|max:80', 'pages' => 'integer']);
        $paths = (new OpenApi('API', '1'))->document($router->routes())['paths'];
        $row = [
            'type' => 'object',
            'required' => ['id', 'title'],
            'properties' => [
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string', 'maxLength' => 80],
                'pages' => ['type' => 'integer'],
            ],
        ];

        $data = 'content.application/json.schema.properties.data';

        self::assertSame($row, self::at($paths, '/books.get.responses.200.' . $data . '.items'));
        self::assertSame($row, self::at($paths, '/books/{id}.get.responses.200.' . $data));
        self::assertSame($row, self::at($paths, '/books.post.responses.201.' . $data));
        self::assertSame($row, self::at($paths, '/books/{id}.patch.responses.200.' . $data));
        self::assertNull(self::at($paths, '/books/{id}.delete.responses.204.content'));
    }

    private static function at(mixed $value, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }
}
