<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Discovery\Summary;

use Exception;
use Orbel\Composition\Discovery\Summary\FieldSummary;
use Orbel\Domain\ListOf;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FieldSummaryTest extends TestCase
{
    #[TestWith(['title', 'string', false], 'a text')]
    #[TestWith(['pages', 'int', true], 'a number that can be missing')]
    #[TestWith(['chapters', 'list<' . FieldSummary::class . '>', false], 'a list')]
    #[TestWith(['words', 'array', false], 'a list that does not say of what')]
    #[TestWith(['cover', 'string|int|null', true], 'one type or another')]
    public function testGivesTheType(string $name, string $type, bool $isNullable): void
    {
        $event = new class {
            public string $title = '';

            public ?int $pages = null;

            /** @var list<FieldSummary> */
            #[ListOf(FieldSummary::class)]
            public array $chapters = [];

            /** @var list<string> */
            public array $words = [];

            public string|int|null $cover = null;
        };

        $field = FieldSummary::of($event::class, $name);

        self::assertSame([$name, $type, $isNullable], [$field->name, $field->type, $field->isNullable]);
    }

    public function testSaysThatAFieldWithoutATypeHoldsAnything(): void
    {
        $field = FieldSummary::of(Exception::class, 'message');

        self::assertSame(['mixed', true], [$field->type, $field->isNullable]);
    }
}
