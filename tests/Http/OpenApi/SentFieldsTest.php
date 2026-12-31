<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use Orbel\Routing\Route;
use Orbel\Tests\Http\OpenApi\Shop\CategoryQueries;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\MarkChapter;
use Orbel\Tests\Routing\Library\RemoveBook;
use Orbel\Tests\Routing\Library\SignInWithCard;
use Paperwork\Documents\Application\ReplaceFile;
use PHPUnit\Framework\TestCase;
use Witness\Parcels\Application\CorrectParcel;

final class SentFieldsTest extends TestCase
{
    public function testReadsThePageAndTheOthersInTheAddress(): void
    {
        $books = WrittenDocument::of(static function (): void {
            Route::get('/v1/books', BookQueries::class, 'listBooks')->public()->maxPageSize(500);
        });

        self::assertSame(
            [
                'query isNew' => ['type' => 'boolean', 'default' => false],
                'query limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 20],
                'query cursor' => ['type' => 'string', 'maxLength' => 10_000],
            ],
            self::schemas($books, '/v1/books', 'get'),
        );
        self::assertNull($books->at('paths', '/v1/books', 'get', 'requestBody'));
    }

    public function testReadsTheFieldsOfASearchInItsBody(): void
    {
        $books = WrittenDocument::of(static function (): void {
            Route::search('/v1/books', BookQueries::class, 'listBooks')->public();
        });

        self::assertSame([], self::schemas($books, '/v1/books/search', 'post'));
        self::assertFalse($books->at('paths', '/v1/books/search', 'post', 'requestBody', 'required'));
    }

    public function testPutsEachFieldWhereTheRouteReadsIt(): void
    {
        $chapters = WrittenDocument::of(static function (): void {
            Route::post('/v1/books/{bookId}/chapters/{chapter}', MarkChapter::class)
                ->public()
                ->header('X-Note', 'note');
        }, acceptsIdempotencyKeys: false);

        self::assertSame(
            ['path bookId', 'path chapter', 'header X-Note'],
            array_keys(self::schemas($chapters, '/v1/books/{bookId}/chapters/{chapter}', 'post')),
        );
        self::assertSame(
            ['type' => 'string', 'format' => 'uuid'],
            self::schemas($chapters, '/v1/books/{bookId}/chapters/{chapter}', 'post')['path bookId'] ?? null,
        );
        self::assertSame(['bookmark'], $chapters->namesAt('components', 'schemas', 'MarkChapterInput', 'properties'));
    }

    public function testAsksForABodyWhenOneOfItsFieldsIsRequired(): void
    {
        $books = WrittenDocument::of(static function (): void {
            Route::post('/v1/books', AddBook::class, 201)->public();
        });

        $body = ['schema' => ['$ref' => '#/components/schemas/BookInput']];
        self::assertSame(
            ['required' => true, 'content' => ['application/json' => $body]],
            $books->at('paths', '/v1/books', 'post', 'requestBody'),
        );
    }

    public function testReceivesAFileInAForm(): void
    {
        $documents = WrittenDocument::of(static function (): void {
            Route::post('/v1/documents/{documentId}/replace-file', ReplaceFile::class, 204);
        });

        $body = ['paths', '/v1/documents/{documentId}/replace-file', 'post', 'requestBody'];
        $file = ['components', 'schemas', 'DocumentsReplaceFileInput', 'properties', 'file'];
        self::assertSame([], $documents->at(...$file));
        self::assertSame('file: 1 MB at most', $documents->at(...$body, ...['description']));
        self::assertSame(
            ['file' => ['contentType' => 'application/pdf, image/png']],
            $documents->at(...$body, ...['content', 'multipart/form-data', 'encoding']),
        );
    }

    public function testAsksForTheVersionOfWhatChanges(): void
    {
        $parcels = WrittenDocument::of(static function (): void {
            Route::patch('/v1/parcels/{parcelId}', CorrectParcel::class)->public()->etag('version');
            Route::delete('/v1/books/{bookId}', RemoveBook::class)->public()->withoutIfMatch();
        });

        self::assertContains('header If-Match', array_keys(self::schemas($parcels, '/v1/parcels/{parcelId}', 'patch')));
        self::assertSame(['path bookId'], array_keys(self::schemas($parcels, '/v1/books/{bookId}', 'delete')));
    }

    public function testSaysWhatMustBeSent(): void
    {
        $document = WrittenDocument::of(static function (): void {
            Route::get('/v1/books', BookQueries::class, 'listBooks')->public();
            Route::get('/v1/categories/{name}', CategoryQueries::class, 'findCategory');
            Route::delete('/v1/categories/{bookId}', RemoveBook::class);
        });

        $address = ['paths', '/v1/categories/{name}'];
        self::assertFalse($document->at('paths', '/v1/books', 'get', 'parameters', 0, 'required'));
        self::assertTrue($document->at(...$address, ...['get', 'parameters', 0, 'required']));
        self::assertTrue($document->at(...$address, ...['delete', 'parameters', 1, 'required']));
        self::assertSame('If-Match', $document->at(...$address, ...['delete', 'parameters', 1, 'name']));
    }

    public function testOffersAKeyToSendAgainWithoutRisk(): void
    {
        $routes = static function (): void {
            Route::post('/v1/books', AddBook::class, 201)->public();
        };

        $key = ['type' => 'string', 'minLength' => 32, 'maxLength' => 255];
        $with = self::schemas(WrittenDocument::of($routes), '/v1/books', 'post');
        $without = self::schemas(WrittenDocument::of($routes, acceptsIdempotencyKeys: false), '/v1/books', 'post');
        self::assertSame([['header Idempotency-Key' => $key], []], [$with, $without]);
    }

    public function testNeverOffersThatKeyForASignIn(): void
    {
        $sessions = WrittenDocument::of(static function (): void {
            Route::post('/v1/card-sessions', SignInWithCard::class, 201)->public()->limitSignInAttempts('card');
        });

        self::assertSame([], self::schemas($sessions, '/v1/card-sessions', 'post'));
    }

    /** @return array<string, mixed> by place and name */
    private static function schemas(WrittenJson $document, string $path, string $method): array
    {
        $schemas = [];

        foreach ($document->namesAt('paths', $path, $method, 'parameters') as $position) {
            $at = ['paths', $path, $method, 'parameters', $position];
            $name = $document->textAt(...$at, ...['in']) . ' ' . $document->textAt(...$at, ...['name']);
            $schemas[$name] = $document->at(...$at, ...['schema']);
        }

        return $schemas;
    }
}
