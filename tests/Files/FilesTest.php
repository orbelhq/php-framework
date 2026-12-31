<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use LogicException;
use Orbel\Files\FileContent;
use Orbel\Tests\Persistence\TestDatabase;
use Paperwork\Documents\Application\AddReport;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FilesTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresAFileThatTheProjectMakes(string $server): void
    {
        $site = new DocumentSite(TestDatabase::empty($server));

        $created = $site->call('POST /v1/reports', '{"content":"day,total"}');

        self::assertSame(201, $created->status);
        self::assertSame([['day,total'], ['kept'], []], [$site->contents(), $site->states(), $site->batches()]);
    }

    #[TestWith(['refused', 'kept'], 'a refused action')]
    #[TestWith(['done', 'removed'], 'an action that succeeds')]
    public function testRemovesAFileOnlyWhenTheActionSucceeds(string $outcome, string $state): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $document = $site->createDocument();

        $site->call("POST {$document}/remove-file", "{\"outcome\":\"{$outcome}\"}");

        self::assertSame([[DocumentSite::PDF], [$state]], [$site->contents(), $site->states()]);
    }

    public function testRefusesATypeThatIsNotWellWritten(): void
    {
        $files = TestDatabase::withCrates('sqlite:')->actionFiles->of(AddReport::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("such as 'text/csv'");

        $files->add(new FileContent('report.csv', "text/csv\r\nSet-Cookie: a", ''));
    }
}
