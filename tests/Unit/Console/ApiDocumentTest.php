<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ApiDocument;
use Orbel\Http\Json;
use PHPUnit\Framework\TestCase;

final class ApiDocumentTest extends TestCase
{
    private const array BODY = ['requestBody' => ['content' => ['application/json' => ['schema' => [
        'type' => 'object',
        'properties' => ['title' => ['type' => 'string']],
    ]]]]];

    public function testTheCollectionGivesItsListAndItsCreation(): void
    {
        $resources = self::resources(['/v1/books' => ['get' => [], 'post' => self::BODY]]);

        [$book] = $resources;

        self::assertSame(['index', 'store'], $book['actions']);
        self::assertSame(['Book', 1, '/books'], [$book['name'], $book['version'], $book['path']]);
    }

    public function testTheMemberGivesItsReadingItsChangeAndItsDeletion(): void
    {
        $resources = self::resources([
            '/v2/books/{bookId}' => ['delete' => [], 'patch' => [], 'get' => []],
            '/v2/books' => ['post' => self::BODY, 'get' => []],
        ]);

        self::assertSame(['index', 'store', 'show', 'update', 'destroy'], $resources[0]['actions']);
    }

    public function testAMethodThatNoActionWritesAddsNothing(): void
    {
        $resources = self::resources([
            '/v1/books' => ['post' => self::BODY],
            '/v1/books/{id}' => ['put' => []],
            '/v1/books/featured' => ['get' => []],
            '/v2/books/{id}' => ['get' => [], 'delete' => []],
        ]);

        self::assertSame(['store'], $resources[0]['actions']);
    }

    public function testAMemberWithoutTheCreationOfItsCollectionIsNoResource(): void
    {
        self::assertSame([], self::resources(['/v1/books/{id}' => ['get' => []], '/v1/books' => ['get' => []]]));
    }

    /**
     * @param array<string, mixed> $paths
     *
     * @return list<array{
     *     name: string,
     *     version: int,
     *     path: string,
     *     rules: array<string, string>,
     *     actions: list<string>,
     * }>
     */
    private static function resources(array $paths): array
    {
        $file = sys_get_temp_dir() . '/orbel-api-document-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($file, Json::encode(['paths' => $paths]));

        try {
            return ApiDocument::read($file, 'api.json')->resources();
        } finally {
            unlink($file);
        }
    }
}
