<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use DateTimeImmutable;
use Orbel\Data\Hydrator;
use Orbel\Data\Model;
use Orbel\Data\ModelException;
use Orbel\Tests\Unit\Database\Product;
use Orbel\Tests\Unit\Database\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The row of a model is what hydrate() reads back into the same model.
 */
final class HydratorRowTest extends TestCase
{
    private const array PRODUCT = [
        'id' => 3,
        'name' => 'Lamp',
        'available' => true,
        'status' => 'published',
        'tags' => ['light'],
        'createdAt' => '2026-12-19T09:30:00+00:00',
    ];

    #[Test]
    public function theRowOfAModelHoldsTheStoredFormOfEachField(): void
    {
        $hydrator = new Hydrator(Product::class);

        self::assertSame(self::PRODUCT, $hydrator->row($hydrator->hydrate(self::PRODUCT)));
    }

    /**
     * @return iterable<string, array{class-string, array<string, mixed>}>
     */
    public static function rows(): iterable
    {
        yield 'a date, a text enum, a list and a boolean' => [Product::class, self::PRODUCT];

        yield 'an integer enum, a float, any value and a missing null' => [Reading::class, [
            'count' => '7', 'ratio' => '2.5', 'on' => 1, 'tags' => '["a"]', 'level' => '2', 'code' => '42',
            'raw' => ['kept'],
        ]];
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $row
     */
    #[Test]
    #[DataProvider('rows')]
    public function aModelReadsTheSameFromItsRow(string $class, array $row): void
    {
        $hydrator = new Hydrator($class);
        $model = $hydrator->hydrate($row);

        self::assertEquals($model, $hydrator->hydrate($hydrator->row($model)));
    }

    #[Test]
    public function theChangesOfAModelAreTheFieldsWhoseStoredFormDiffers(): void
    {
        $hydrator = new Hydrator(Product::class);
        $product = $hydrator->hydrate(self::PRODUCT);
        $changed = self::product(3, new DateTimeImmutable('2026-12-19T09:30:00Z'));
        $later = self::product(3, new DateTimeImmutable('2026-12-19T11:30:00+01:00'));

        self::assertSame([], $hydrator->changes($hydrator->row($product), $product));
        self::assertSame(
            ['status' => 'draft'],
            $hydrator->changes($hydrator->row($product), $changed),
        );
        self::assertSame(
            ['status' => 'draft', 'createdAt' => '2026-12-19T10:30:00+00:00'],
            $hydrator->changes($hydrator->row($product), $later),
        );
    }

    #[Test]
    public function aChangeOfTheIdIsRefused(): void
    {
        $hydrator = new Hydrator(Product::class);
        $product = $hydrator->hydrate(self::PRODUCT);

        $this->expectExceptionObject(new ModelException(
            Product::class . ' cannot change its id: a change returns the model it received, changed.',
        ));

        $hydrator->changes($hydrator->row($product), self::product(4, $product->createdAt));
    }

    /**
     * The lamp, in draft.
     */
    private static function product(int $id, DateTimeImmutable $createdAt): Product
    {
        return Model::make(Product::class, [
            'id' => $id,
            'name' => 'Lamp',
            'available' => true,
            'status' => Status::Draft,
            'tags' => ['light'],
            'createdAt' => $createdAt,
        ]);
    }
}
