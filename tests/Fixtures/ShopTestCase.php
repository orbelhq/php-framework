<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Testing\TestCase;
use Orbel\Testing\TestResponse;
use Override;

/**
 * Base class of the tests that call `tests/Fixtures/Shop`, a small project as the skeleton writes one.
 */
abstract class ShopTestCase extends TestCase
{
    protected const string BOOKS = '/v2/books';

    protected const string DUNE = '/v2/books/1';

    /** What a request that creates a book sends. */
    protected const array BOOK = ['isbn' => 'dune-1965', 'title' => 'Dune', 'price' => 9.5, 'tags' => ['desert']];

    /** What the API answers of this book, the first one. */
    protected const array STORED = ['id' => 1]
        + ['isbn' => 'dune-1965', 'title' => 'Dune', 'price' => 9.5, 'status' => 'draft', 'tags' => ['desert']]
        + ['published_at' => null];

    #[Override]
    protected function folder(): string
    {
        return __DIR__ . '/Shop';
    }

    protected function createDune(): TestResponse
    {
        return $this->post(self::BOOKS, self::BOOK)->assertCreated();
    }
}
