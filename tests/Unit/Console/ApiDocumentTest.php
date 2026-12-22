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

    public function testTheReferencesOfTheBodyTheSchemaAndThePropertiesAreFollowed(): void
    {
        $components = ['components' => [
            'requestBodies' => ['NewBook' => ['content' => [
                'application/json' => ['schema' => ['$ref' => '#/components/schemas/Book']],
            ]]],
            'schemas' => [
                'Book' => ['type' => 'object', 'required' => ['genre'], 'properties' => [
                    'genre' => ['$ref' => '#/components/schemas/Genre'],
                    'author' => ['$ref' => '#/components/schemas/Author'],
                ]],
                'Genre' => ['type' => 'string', 'enum' => ['poem', 'novel']],
                'Author' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
            ],
        ]];
        $paths = ['/v1/books' => ['post' => ['requestBody' => ['$ref' => '#/components/requestBodies/NewBook']]]];

        $resources = self::document(['paths' => $paths, ...$components])->resources();

        self::assertSame(['genre' => 'required|string|in:poem,novel', 'author' => 'array'], $resources[0]['rules']);
    }

    public function testABodyWithoutPropertiesIsNoResourceAndItsOperationIsNotWritten(): void
    {
        $body = ['content' => ['application/json' => ['schema' => ['allOf' => [['type' => 'object']]]]]];
        $document = self::document(['paths' => ['/v1/books' => ['post' => ['requestBody' => $body]]]]);

        self::assertSame([], $document->resources());
        self::assertSame(['POST /v1/books'], $document->ignored([]));
    }

    public function testAPathGivenByAReferenceIsRead(): void
    {
        $document = self::document([
            'paths' => ['/v1/books' => ['$ref' => '#/components/pathItems/Books']],
            'components' => ['pathItems' => ['Books' => ['get' => [], 'post' => self::BODY]]],
        ]);

        self::assertSame(['index', 'store'], $document->resources()[0]['actions']);
    }

    public function testAPathInKebabCaseNamesItsModelInPascalCase(): void
    {
        $resources = self::resources([
            '/v1/loan-requests' => ['post' => self::BODY],
            '/v1/loan-requests/{id}' => ['get' => []],
        ]);

        self::assertSame(['LoanRequest', '/loan-requests'], [$resources[0]['name'], $resources[0]['path']]);
        self::assertSame(['store', 'show'], $resources[0]['actions']);
    }

    public function testTheOperationsOfTheResourcesAreWrittenTheOthersAreNot(): void
    {
        $document = self::document(['paths' => [
            '/v1/books' => ['get' => [], 'post' => self::BODY, 'put' => [], 'summary' => 'Books'],
            '/v1/books/{id}' => ['get' => [], 'head' => []],
            '/v1/ping' => array_fill_keys(['trace', 'patch', 'head', 'options', 'delete', 'post', 'put', 'get'], []),
            '7' => ['get' => []],
        ]]);
        $ping = ['GET', 'PUT', 'POST', 'DELETE', 'OPTIONS', 'HEAD', 'PATCH', 'TRACE'];
        $pings = array_map(static fn(string $method): string => $method . ' /v1/ping', $ping);

        self::assertSame(
            ['PUT /v1/books', 'HEAD /v1/books/{id}', ...$pings, 'GET 7'],
            $document->ignored($document->resources()[0]['operations']),
        );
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
        return self::document(['paths' => $paths])->resources();
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function document(array $document): ApiDocument
    {
        $file = sys_get_temp_dir() . '/orbel-api-document-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($file, Json::encode($document));

        try {
            return ApiDocument::read($file, 'api.json');
        } finally {
            unlink($file);
        }
    }
}
