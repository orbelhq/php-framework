<?php

declare(strict_types=1);

namespace Orbel\Tests\Application;

use DateTimeImmutable;
use Orbel\Application\Json;
use Orbel\Application\UnreadableView;
use Orbel\Application\View;
use Orbel\Application\ViewReader;
use Orbel\Composition\Discovery\ProjectClasses;
use Orbel\Decimal\Decimal;
use Orbel\Tests\Cache\Library\ChoicesView;
use Orbel\Tests\Cache\Library\LoanCardView;
use Orbel\Tests\Cache\Library\PagesView;
use Orbel\Tests\Cache\Library\ShelfMark;
use Orbel\Tests\Cache\Library\TitleView;
use Orbel\Tests\Persistence\Warehouse\BoxId;
use Orbel\Tests\Persistence\Warehouse\CrateState;
use Orbel\Tests\Routing\Library\Price;
use Orbel\Tests\Routing\Library\Shelf;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ViewReaderTest extends TestCase
{
    #[Before]
    public static function readTheViews(): void
    {
        ProjectClasses::readAtTheStart(ProjectClasses::andWhatTheyName([
            ChoicesView::class, LoanCardView::class, PagesView::class,
        ]));
    }

    #[TestWith([1.0], 'a whole rate')]
    #[TestWith([0.1], 'a rate')]
    public function testMakesTheSameViewAgain(float $rate): void
    {
        $card = self::card($rate);

        self::assertEquals($card, ViewReader::read(LoanCardView::class, self::json($card)));
    }

    public function testGivesTheTimeInUtc(): void
    {
        $read = ViewReader::read(LoanCardView::class, self::json(self::card(1.0)));

        self::assertSame('2026-12-30T10:00:00.123+00:00', $read->lentAt->format('Y-m-d\TH:i:s.vP'));
    }

    #[TestWith(['{}'], 'a field that the view has now')]
    #[TestWith(['{"title":"Emma","subtitle":""}'], 'a field that the view had before')]
    #[TestWith(['{"name":"Emma"}'], 'a field that has another name')]
    #[TestWith(['{"title":4}'], 'a field that has another type')]
    #[TestWith(['{"title":null}'], 'a field that is never null')]
    #[TestWith(['[]'], 'a list')]
    public function testRefusesAnotherView(string $json): void
    {
        $this->expectException(UnreadableView::class);

        ViewReader::read(TitleView::class, json_decode($json));
    }

    #[TestWith(['state', 'lost'], 'a value that the enum no longer has')]
    #[TestWith(['state', null], 'an enum that is empty')]
    #[TestWith(['state', true], 'an enum of another type')]
    #[TestWith(['lentAt', 'yesterday'], 'a time that is not one')]
    #[TestWith(['weight', 'heavy'], 'a number that is not one')]
    #[TestWith(['titles', [null]], 'a list that holds nothing')]
    #[TestWith(['titles', 'Emma'], 'a list that is a text')]
    #[TestWith(['isLate', 'no'], 'a boolean that is a text')]
    public function testRefusesAFieldThatItCannotRead(string $field, mixed $value): void
    {
        $json = self::json(self::card(1.0));
        $json->{$field} = $value;

        $this->expectException(UnreadableView::class);

        ViewReader::read(LoanCardView::class, $json);
    }

    public function testGivesTheFieldsThatAreEmpty(): void
    {
        self::assertEquals(new ChoicesView(), ViewReader::read(ChoicesView::class, self::json(new ChoicesView())));
    }

    #[TestWith(['code', 'abc'], 'one of several types')]
    #[TestWith(['anything', 'abc'], 'no type')]
    #[TestWith(['at', '2026-12-30T10:00:00.000Z'], 'an interface')]
    #[TestWith(['stock', 'five'], 'another type')]
    #[TestWith(['titles', [null]], 'a list that holds nothing')]
    public function testNeverShowsAsEmptyWhatItCannotRead(string $field, mixed $value): void
    {
        $json = self::json(new ChoicesView());
        $json->{$field} = $value;

        $this->expectException(UnreadableView::class);
        $this->expectExceptionMessage("{$field} cannot be read again.");

        ViewReader::read(ChoicesView::class, $json);
    }

    public function testAsksWhatAListHolds(): void
    {
        $this->expectException(UnreadableView::class);
        $this->expectExceptionMessage('Write #[ListOf(…)] before each list of a view');

        ViewReader::read(PagesView::class, (object) ['pages' => [1, 2]]);
    }

    public function testMakesNoOtherClass(): void
    {
        ProjectClasses::readAtTheStart([TitleView::class]);

        $this->expectException(UnreadableView::class);
        $this->expectExceptionMessage('is not a class of this project');

        ViewReader::read(self::unknownView()::class, (object) []);
    }

    private static function unknownView(): View
    {
        return new readonly class extends View {};
    }

    private static function json(View $view): stdClass
    {
        $json = json_decode(Json::write($view));

        return $json instanceof stdClass ? $json : new stdClass();
    }

    private static function card(float $rate): LoanCardView
    {
        return new LoanCardView(
            BoxId::new(),
            new Shelf(4),
            new Price(12, 'EUR'),
            new Decimal('1.25'),
            $rate,
            CrateState::Open,
            new DateTimeImmutable('2026-12-30T11:00:00.123+01:00'),
            new TitleView('Emma'),
            [new TitleView('Persuasion')],
            ShelfMark::none(),
            null,
            true,
        );
    }
}
