<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class StoredFilesTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheFileOfASavedDocument(string $server): void
    {
        $site = new DocumentSite(TestDatabase::empty($server));

        $site->createDocument();

        self::assertSame([[DocumentSite::PDF], ['kept'], []], self::left($site));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testErasesTheFileThatAnotherOneReplaces(string $server): void
    {
        $site = new DocumentSite(TestDatabase::empty($server));
        $document = $site->createDocument();

        $replaced = $site->upload("POST {$document}/replace-file", DocumentSite::form('%PDF-1.4'));

        self::assertSame(204, $replaced->status);
        self::assertSame([['%PDF-1.4'], ['kept'], []], self::left($site));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testErasesTheFileOfARemovedDocument(string $server): void
    {
        $site = new DocumentSite(TestDatabase::empty($server));
        $document = $site->createDocument();

        self::assertSame(204, $site->call("POST {$document}/remove", '')->status);
        self::assertSame([[DocumentSite::PDF], ['removed'], []], self::left($site));

        $site->clean();
        self::assertSame([[], [], []], self::left($site));
    }

    public function testNeverErasesAKeptFile(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $site->createDocument();
        $kept = $site->base->readSide->rows(Statement::of('SELECT id FROM stored_files', []));

        $site->files()->erase(array_map(static fn(Row $row): string => $row->text('id'), $kept));

        self::assertSame([1, [[DocumentSite::PDF], ['kept'], []]], [count($kept), self::left($site)]);
    }

    public function testKeepsTheFirstFileWhenItsReplacementIsRefused(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $document = $site->createDocument();

        $refused = $site->upload("POST {$document}/replace-file", DocumentSite::form('%PDF-1.4', 'refused'));

        self::assertSame('document_refused', $refused->errorCode);
        self::assertSame([[DocumentSite::PDF], ['kept'], []], self::left($site));
    }

    public function testChangesNothingWithoutAFile(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $document = $site->createDocument();

        self::assertSame(204, $site->upload("POST {$document}/replace-file", '--b--')->status);
        self::assertSame([[DocumentSite::PDF], ['kept'], []], self::left($site));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesTheFileOfAnotherDocument(string $server): void
    {
        $site = new DocumentSite(TestDatabase::empty($server));
        $document = $site->createDocument();

        $shared = $site->call("POST {$document}/share-file", '');

        self::assertSame([404, 'file_not_found'], [$shared->status, $shared->errorCode]);
        self::assertSame([[DocumentSite::PDF], ['kept'], []], self::left($site));
    }

    public function testStoresOneFileWhenARequestComesTwice(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'), ['IDEMPOTENCY_STORE' => 'database']);
        $key = ['idempotency-key' => '01a2bf1d-e9d1-7391-8617-055f7d613e48'];

        $first = $site->upload('POST /v1/documents', DocumentSite::form(DocumentSite::PDF), $key);
        $anotherBoundary = str_replace('--b', '--c', DocumentSite::form(DocumentSite::PDF));
        $second = $site->upload('POST /v1/documents', $anotherBoundary, $key);
        $other = $site->upload('POST /v1/documents', DocumentSite::form('%PDF-1.4'), $key);

        self::assertSame([201, $first->content], [$second->status, $second->content]);
        self::assertSame('idempotency_key_reused', $other->errorCode);
        self::assertSame([[DocumentSite::PDF], ['kept'], []], self::left($site));
    }

    /** @return array{list<string>, list<string>, list<string>} */
    private static function left(DocumentSite $site): array
    {
        return [$site->contents(), $site->states(), $site->batches()];
    }
}
