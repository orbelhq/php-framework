<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use InvalidArgumentException;
use Orbel\Data\Page;
use Orbel\Data\PageRequest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    public function testTheLastPageCountsAStartedPage(): void
    {
        self::assertSame(1, new Page([], 0, new PageRequest())->meta()['last_page']);
        self::assertSame(2, new Page([], 21, new PageRequest())->meta()['last_page']);
    }

    public function testAPageMapsItsRowsAndKeepsItsCount(): void
    {
        $page = new Page([1, 2], 53, new PageRequest(2, 20));
        $texts = $page->map(strval(...));

        self::assertSame(['1', '2'], $texts->rows);
        self::assertSame(['page' => 2, 'per_page' => 20, 'total' => 53, 'last_page' => 3], $texts->meta());
    }

    public function testAQueryAsksForAPage(): void
    {
        self::assertSame(40, PageRequest::of(['page' => '3', 'per_page' => 20])->offset());
        self::assertEquals(new PageRequest(1, 20), PageRequest::of([]));
    }

    /**
     * @param array<string, mixed> $query
     */
    #[TestWith([['page' => '0']])]
    #[TestWith([['page' => 'two']])]
    #[TestWith([['page' => ['1']]])]
    #[TestWith([['per_page' => '101']])]
    #[TestWith([['per_page' => '0']])]
    #[TestWith([['page' => '9223372036854775807']])]
    #[TestWith([['page' => '1000000001']])]
    #[TestWith([['page' => '01']])]
    #[TestWith([['page' => '+1']])]
    public function testAPageOutOfTheLimitsIsRefused(array $query): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException('Use page between 1 and 1000000000 and per_page between 1 and 100.'),
        );

        PageRequest::of($query);
    }
}
