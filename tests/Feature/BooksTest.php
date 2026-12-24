<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Orbel\Domain\TakenException;
use Orbel\Tests\Fixtures\Shop\Books\BookService;
use Orbel\Tests\Fixtures\ShopTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * What a domain written as the skeleton writes one answers.
 */
final class BooksTest extends ShopTestCase
{
    public function testABookIsCreatedShownChangedThenDeleted(): void
    {
        $this->createDune()->assertHeader('Location', self::DUNE)->assertJson(['data' => self::STORED]);
        $this->get(self::DUNE)->assertOk()->assertJson(['data' => self::STORED]);
        $this->patch(self::DUNE, ['title' => 'Dune I'])
            ->assertOk()
            ->assertJson(['data' => array_replace(self::STORED, ['title' => 'Dune I'])]);
        $this->delete(self::DUNE)->assertNoContent();
        $this->get(self::DUNE)->assertNotFound()->assertJsonPath('detail', 'Nothing in books has the id 1.');
    }

    public function testAListIsFilteredSortedAndCutInPages(): void
    {
        self::assertSame(['books' => 3], $this->app()->seed());
        $this->post('/v2/books/2/publish');

        $this->get('/v2/books?sort=-id&per_page=2')
            ->assertJsonPath('data.0.id', 3)
            ->assertJsonPath('data.1.status', 'published')
            ->assertJsonPath('meta', ['page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2]);
        $this->get('/v2/books?status=draft')->assertJsonPath('meta.total', 2);
        $this->get('/v2/books?status=lost')->assertInvalid('status');
        $this->get('/v2/books?status=&sort=&page=&per_page=')->assertOk()->assertJsonPath('meta.total', 3);
    }

    public function testSeedsAreStoredTogetherOrNotAtAll(): void
    {
        $this->post(self::BOOKS, ['isbn' => 'seed-3'] + self::BOOK)->assertCreated();

        try {
            $this->app()->seed();
            self::fail('The third book has a taken ISBN.');
        } catch (TakenException) {
            $this->get('/v2/books')->assertJsonPath('meta.total', 1);
        }
    }

    public function testANumberWrittenAsATextIsRefusedInJsonOnly(): void
    {
        $this->post(self::BOOKS, ['price' => '12.5'] + self::BOOK)->assertInvalid('price');
    }

    public function testAnIsbnIsTakenOnceWhateverItsCase(): void
    {
        $this->createDune();

        $this->post(self::BOOKS, ['isbn' => 'DUNE-1965'] + self::BOOK)
            ->assertInvalid('isbn')
            ->assertJsonPath('errors.isbn', ['The isbn field is already taken.']);
        $this->patch(self::DUNE, ['isbn' => 'dune-1965'])->assertOk();
    }

    public function testARuleOfTheModelRefusesTheSecondTime(): void
    {
        $this->createDune();

        $this->post(self::DUNE . '/publish')->assertJsonPath('data.published_at', '2026-12-23T10:00:00Z');
        $this->post(self::DUNE . '/publish')
            ->assertStatus(409)
            ->assertJsonPath('detail', 'The book is already published.');
        $this->post('/v2/books/9/publish')->assertNotFound();
    }

    public function testAWriteOnAVersionThatTheClientDidNotReadIsRefused(): void
    {
        $this->createDune();
        $read = ['If-Match' => $this->get(self::DUNE)->header('ETag')];

        $this->patch(self::DUNE, ['title' => 'Dune I'], $read)->assertOk();
        $this->patch(self::DUNE, ['title' => 'Dune II'], $read)->assertStatus(412)->assertJsonPath(
            'detail',
            'If-Match does not name the current version of the resource: read it again, then retry.',
        );
        $this->delete(self::DUNE, $read)->assertStatus(412);
        $this->get(self::DUNE)->assertJsonPath('data.title', 'Dune I');
        $this->delete(self::DUNE, ['If-Match' => '*'])->assertNoContent();
    }

    public function testIfNoneMatchRefusesAWriteOnTheVersionThatItNames(): void
    {
        $this->createDune();
        $tag = $this->get(self::DUNE)->header('ETag');

        $detail = 'If-None-Match names the current version of the resource: it was not changed.';

        foreach (['*', $tag, 'W/' . $tag, '"other", ' . $tag] as $header) {
            $this->patch(self::DUNE, ['title' => 'No'], ['If-None-Match' => $header])
                ->assertStatus(412)
                ->assertJsonPath('detail', $detail);
        }

        $this->patch(self::DUNE, ['title' => 'Yes'], ['If-None-Match' => '"other"'])->assertOk();
    }

    public function testAnotherDomainFindsABookThroughItsService(): void
    {
        $this->createDune();

        self::assertSame('Dune', $this->service(BookService::class)->find(1)->title);
    }

    public function testTheLocationIgnoresTheSlashAtTheEndOfThePath(): void
    {
        $this->post('/v2/books/', self::BOOK)->assertHeader('Location', self::DUNE);
        $this->post('/books', ['isbn' => 'other'] + self::BOOK, ['Accept-Version' => '2'])
            ->assertHeader('Location', '/v2/books/2');
    }

    #[TestWith(['/v2/books?per_page=101', 400])]
    #[TestWith(['/v2/books?page=0', 400])]
    #[TestWith(['/v2/books?page=9223372036854775807', 400])]
    #[TestWith(['/v2/books?page=99999999999999999999', 400])]
    #[TestWith(['/v2/books?page=1000000000&per_page=100', 200])]
    #[TestWith(['/v2/books?page=0&page=2', 200])]
    #[TestWith(['/v2/books?page=1000000001', 400])]
    #[TestWith(['/v2/books?page=%201', 400])]
    #[TestWith(['/v2/books?page[]=1', 400])]
    #[TestWith(['/v2/books?page%5B0%5D=1&page=1', 400])]
    #[TestWith(['/v2/books?per_page[a]=1', 400])]
    #[TestWith(['/v2/books?pages[]=1', 200])]
    #[TestWith(['/v2/books?title=caf%C3%A9', 200])]
    #[TestWith(['/v2/books?status=%FF', 422])]
    public function testTheQueryIsRefusedBeforeTheTableIsRead(string $uri, int $status): void
    {
        $this->get($uri)->assertStatus($status);
    }

    public function testADeprecatedVersionSaysSoOnEachAnswer(): void
    {
        $this->get('/v1/books')
            ->assertHeader('Deprecation', '@1798761600')
            ->assertHeader('Sunset', 'Thu, 01 Jul 2027 00:00:00 GMT');
        $this->get('/v1/books/7')->assertNotFound()->assertHeader('Deprecation', '@1798761600');
        $this->get('/books', ['Accept-Version' => 'v1'])->assertHeader('Deprecation', '@1798761600');
        $this->get('/v2/books')->assertHeader('Deprecation', '');
    }
}
