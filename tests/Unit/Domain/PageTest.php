<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Domain;

use InvalidArgumentException;
use Orbel\Domain\Page;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    public function testAQueryGivesThePageItAsksFor(): void
    {
        self::assertEquals(new Page(3, 50), Page::fromQuery(['page' => '3', 'per_page' => 50, 'sort' => 'name']));
        self::assertEquals(new Page(1, 20), Page::fromQuery([]));
    }

    /**
     * @param array<string, mixed> $query
     */
    #[TestWith([['page' => '0']])]
    #[TestWith([['page' => '-1']])]
    #[TestWith([['page' => '1.5']])]
    #[TestWith([['page' => ['2']]])]
    #[TestWith([['per_page' => '0']])]
    #[TestWith([['per_page' => '101']])]
    public function testAQueryThatAsksForNoPageIsRefused(array $query): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('Use page >= 1 and per_page between 1 and 100.'));

        Page::fromQuery($query);
    }

    public function testAPageOutOfItsBoundsInTheCodeIsAnError(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Page(size: Page::MAX_SIZE + 1);
    }
}
