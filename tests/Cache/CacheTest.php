<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use InvalidArgumentException;
use LogicException;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Tests\Cache\Library\PagesView;
use Orbel\Tests\Cache\Library\TitleView;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CacheTest extends TestCase
{
    private const string TITLE = TitleView::class;

    private const string PAGES = PagesView::class;

    public function testRunsTheQueryOnce(): void
    {
        $library = new KeptLibrary();
        self::assertSame(['Emma', 'Emma'], [$library->title('Emma'), $library->title('Persuasion')]);
        self::assertSame(['Emma'], $library->reads);
    }

    public function testKeepsAList(): void
    {
        $library = new KeptLibrary();
        $read = static fn(): array => [$library->read('Emma'), $library->read('Persuasion')];

        $first = $library->cache->remember('titles', 60, $read)->list(TitleView::class);
        $again = $library->cache->remember('titles', 60, $read)->list(TitleView::class);

        self::assertEquals([new TitleView('Emma'), new TitleView('Persuasion')], $again);
        self::assertEquals($first, $again);
        self::assertCount(2, $library->reads);
    }

    public function testKeepsAnEmptyList(): void
    {
        $library = new KeptLibrary();
        $library->cache->remember('titles', 60, static fn(): array => [])->list(TitleView::class);

        $again = $library->cache
            ->remember('titles', 60, static fn(): array => [$library->read('Emma')])
            ->list(TitleView::class);

        self::assertSame([], $again);
    }

    #[TestWith([null], 'the last one')]
    #[TestWith(['after-emma'], 'one that another follows')]
    public function testKeepsAPage(?string $nextCursor): void
    {
        $library = new KeptLibrary();
        $read = static fn(): Page => new Page([$library->read('Emma')], $nextCursor);

        $library->cache->remember('titles', 60, $read)->page(TitleView::class);
        $again = $library->cache->remember('titles', 60, $read)->page(TitleView::class);

        self::assertEquals(new Page([new TitleView('Emma')], $nextCursor), $again);
        self::assertCount(1, $library->reads);
    }

    public function testNeitherReadsNorKeepsWhatTheCopyOfTheDatabaseGives(): void
    {
        $library = new KeptLibrary(copy: TestDatabase::empty('sqlite:'));
        $library->title('Emma');

        $read = $library->base->readSide->fromReplica(static fn(): string => $library->title('Persuasion'));

        self::assertSame('Persuasion', $read);
        self::assertSame('Emma', $library->title('Persuasion'));
    }

    public function testReadsAgainWhatIsNotJson(): void
    {
        $library = new KeptLibrary();
        $library->title('Emma');
        $library->kept->set($library->kept->onlyName(), 'a text', 60);

        self::assertSame('Persuasion', $library->title('Persuasion'));
    }

    public function testForgets(): void
    {
        $library = new KeptLibrary();
        $library->title('Emma');
        $library->cache->forget('title');

        self::assertSame('Persuasion', $library->title('Persuasion'));
    }

    public function testForgetsOnlyOnceTheChangeIsStored(): void
    {
        $library = new KeptLibrary();
        $library->title('Emma');

        $library->base->transaction->run(static function () use ($library): void {
            $library->cache->forget('title');
            self::assertNotSame([], $library->kept->names());
        });

        self::assertSame([], $library->kept->names());
    }

    public function testForgetsNothingWhenTheChangeIsRefused(): void
    {
        $library = new KeptLibrary();
        $library->title('Emma');

        try {
            $library->base->transaction->run(static function () use ($library): void {
                $library->cache->forget('title');

                throw new RuntimeException('Refused.');
            });
        } catch (RuntimeException $refusal) {
            self::assertSame('Refused.', $refusal->getMessage());
        }

        self::assertSame('Emma', $library->title('Persuasion'));
    }

    public function testNeitherReadsNorKeepsDuringATransaction(): void
    {
        $library = new KeptLibrary();
        $library->title('Emma');

        $read = $library->base->transaction->run(static fn(): string => $library->title('Persuasion'));

        self::assertSame('Persuasion', $read);
        self::assertSame('Emma', $library->title('Persuasion'));
    }

    public function testNeitherReadsNorKeepsWhileARouteReadsOneMoment(): void
    {
        $library = new KeptLibrary();
        $library->title('Emma');

        $read = $library->base->readSide->repeatableRead(static fn(): string => $library->title('Persuasion'));

        self::assertSame('Persuasion', $read);
        self::assertSame('Emma', $library->title('Persuasion'));
    }

    /** @param array<string, mixed> $kept */
    #[TestWith([[]])]
    #[TestWith([['class' => self::PAGES, 'shown' => ['title' => 'Old']]], 'another view')]
    #[TestWith([['class' => self::TITLE, 'shown' => ['name' => 'Old']]], 'a view before a change')]
    #[TestWith([['class' => self::TITLE, 'shown' => [['title' => 'Old']]]], 'a list')]
    #[TestWith([['class' => self::TITLE]], 'nothing')]
    public function testReadsAgainWhatItCannotRead(array $kept): void
    {
        $library = new KeptLibrary();
        $library->title('Emma');
        $library->kept->set($library->kept->onlyName(), json_encode($kept), 60);

        self::assertSame('Persuasion', $library->title('Persuasion'));
        self::assertSame('Persuasion', $library->title('Emma'));
    }

    #[TestWith([null], 'nothing')]
    #[TestWith(['Emma'], 'a text')]
    #[TestWith([['Emma']], 'a list of texts')]
    #[TestWith([new PagesView([1])], 'another view')]
    #[TestWith([[new TitleView('Emma')]], 'a list of this view')]
    public function testRefusesAnythingButTheNamedView(mixed $shown): void
    {
        $library = new KeptLibrary();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Name its view in get(), list() or page().');

        $library->cache->remember('title', 60, static fn(): mixed => $shown)->get(TitleView::class);
    }

    #[TestWith(['list'])]
    #[TestWith(['page'])]
    public function testRefusesOneViewInPlaceOfSeveral(string $form): void
    {
        $library = new KeptLibrary();
        $query = $library->cache->remember('title', 60, static fn(): TitleView => $library->read('Emma'));

        $this->expectException(LogicException::class);

        $form === 'list' ? $query->list(TitleView::class) : $query->page(TitleView::class);
    }

    public function testRefusesAListInPlaceOfAPage(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('This is not a page.');

        new KeptLibrary()->cache->remember('titles', 60, static fn(): array => [])->page(TitleView::class);
    }

    public function testRefusesAViewThatItCouldNotReadAgain(): void
    {
        $library = new KeptLibrary();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Write #[ListOf(…)] before each list of a view');

        $library->cache->remember('pages', 60, static fn(): View => new PagesView([1]))->get(PagesView::class);
    }

    #[TestWith([1])]
    #[TestWith([31_536_000], 'a year')]
    public function testKeepsForTheseSeconds(int $seconds): void
    {
        $library = new KeptLibrary();
        $query = $library->cache->remember('title', $seconds, static fn(): TitleView => $library->read('Emma'));
        $query->get(TitleView::class);

        self::assertEqualsWithDelta(time() + $seconds, $library->kept->lastEnd(), 1);
    }

    #[TestWith([0])]
    #[TestWith([31_536_001], 'more than a year')]
    public function testRefusesAnotherTime(int $seconds): void
    {
        $library = new KeptLibrary();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("\"title\" cannot be kept for {$seconds} seconds. Write 1 to 31536000 (R4).");

        $library->cache->remember('title', $seconds, static fn(): TitleView => $library->read('Emma'));
    }

    public function testGivesEachStoreANameThatItAccepts(): void
    {
        $library = new KeptLibrary();
        $name = str_repeat('a name with { and é', 100);
        $library->cache->remember($name, 60, static fn(): TitleView => $library->read('Emma'))->get(TitleView::class);

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $library->kept->onlyName());
    }

    public function testAnswersWhileTheDriverFails(): void
    {
        $library = new KeptLibrary(new ProjectCache(failure: 'No space left.'));

        $logs = Reader::ofTheLogs();

        self::assertSame(['Emma', 'Persuasion'], [$library->title('Emma'), $library->title('Persuasion')]);
        self::assertContains('cache.failed', array_column($logs->lines(), 'event.name'));
    }
}
