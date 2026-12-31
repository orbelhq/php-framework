<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use Bookshop\Buyers\Application\SignIn;
use Closure;
use Orbel\Routing\Route;
use Orbel\Tests\Http\OpenApi\Shop\CategoryQueries;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\RemoveBook;
use Paperwork\Documents\Application\DocumentQueries;
use PHPUnit\Framework\TestCase;

final class AnswersTest extends TestCase
{
    private const array BOOK = ['$ref' => '#/components/schemas/BookView'];

    public function testSaysWhereACreationIs(): void
    {
        $answers = self::answers(static fn(): Route => Route::post('/v1/books', AddBook::class, 201)
            ->public()
            ->etag('version'));
        $text = ['schema' => ['type' => 'string']];

        self::assertSame(
            [
                'description' => 'Created',
                'headers' => ['Location' => $text, 'ETag' => $text],
                'content' => ['application/json' => ['schema' => self::BOOK]],
            ],
            $answers->at(201),
        );
    }

    public function testAnswersNothingWithoutAView(): void
    {
        $answers = self::answers(static fn(): Route => Route::delete('/v1/books/{bookId}', RemoveBook::class)
            ->public());

        self::assertSame(['description' => 'No Content'], $answers->at(204));
        self::assertNull($answers->at(200));
    }

    public function testDescribesAPage(): void
    {
        $answers = self::answers(static fn(): Route => Route::get('/v1/loans', BookQueries::class, 'listLoans'));

        self::assertSame(
            [
                'items' => ['type' => 'array', 'items' => self::BOOK],
                'nextCursor' => ['type' => ['string', 'null']],
            ],
            $answers->at(200, 'content', 'application/json', 'schema', 'properties'),
        );
        self::assertSame(
            ['items', 'nextCursor'],
            $answers->at(200, 'content', 'application/json', 'schema', 'required'),
        );
    }

    public function testSaysThatAnAnswerCanBeEmpty(): void
    {
        $answers = self::answers(static fn(): Route => Route::get(
            '/v1/categories/{name}',
            CategoryQueries::class,
            'findCategory',
        ));

        self::assertSame([200, 204, 429, 'default'], $answers->namesAt());
    }

    public function testDescribesEachViewThatCanAnswer(): void
    {
        $answers = self::answers(static fn(): Route => Route::get(
            '/v1/things/{name}',
            CategoryQueries::class,
            'getCategoryOrLoan',
        ));

        self::assertSame(
            ['anyOf' => [
                ['$ref' => '#/components/schemas/CategoryView'],
                ['$ref' => '#/components/schemas/LoanView'],
            ]],
            $answers->at(200, 'content', 'application/json', 'schema'),
        );
    }

    public function testCountsTheSignIns(): void
    {
        $answers = self::answers(static fn(): Route => Route::post('/v1/sessions', SignIn::class, 201)
            ->public()
            ->limitSignInAttempts('name'));

        self::assertStringContainsString('20 per 15 minutes per ip', $answers->textAt(429, 'description'));
    }

    public function testSaysThatASignInCanHaveOneMoreStep(): void
    {
        $answers = self::answers(static fn(): Route => Route::post('/v1/sessions', SignIn::class, 201)
            ->public()
            ->limitSignInAttempts('name'));

        self::assertSame([201, 202, 429, 'default'], $answers->namesAt());
        self::assertSame(
            ['$ref' => '#/components/schemas/NextStep'],
            $answers->at(202, 'content', 'application/json', 'schema'),
        );
    }

    public function testSendsAFileOfAnyType(): void
    {
        $answers = self::answers(static fn(): Route => Route::file(
            '/v1/documents/{documentId}/file',
            DocumentQueries::class,
            'getFile',
        ));

        self::assertSame(['*/*' => []], $answers->at(200, 'content'));
    }

    public function testSaysEachLimitOfTheCaller(): void
    {
        $answers = self::answers(static fn(): Route => Route::post('/v1/books', AddBook::class, 201)
            ->public()
            ->limit('10 per day'));

        self::assertSame(
            'Too Many Requests: 600 per minute per caller, 10 per day per caller',
            $answers->at(429, 'description'),
        );
        self::assertSame(['Retry-After'], $answers->namesAt(429, 'headers'));
    }

    public function testDescribesEveryOtherRefusalOnce(): void
    {
        $answers = self::answers(static fn(): Route => Route::get('/v1/loans', BookQueries::class, 'listLoans'));

        self::assertSame(
            ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]],
            $answers->at('default', 'content'),
        );
    }

    /** @param Closure(): Route $route */
    private static function answers(Closure $route): WrittenJson
    {
        $document = WrittenDocument::of($route);
        $path = $document->namesAt('paths')[0] ?? '';
        $method = $document->namesAt('paths', $path)[0] ?? '';

        return WrittenJson::of($document->at('paths', $path, $method, 'responses'));
    }
}
