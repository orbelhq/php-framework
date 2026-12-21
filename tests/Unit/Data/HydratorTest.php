<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Hydrator;
use Orbel\Data\ModelException;
use Orbel\Tests\Unit\Database\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HydratorTest extends TestCase
{
    private const array PRODUCT = [
        'id' => 1,
        'name' => 'Lamp',
        'available' => true,
        'status' => 'draft',
        'tags' => '[]',
        'createdAt' => '2026-12-18 10:00:00',
    ];

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function unconvertibleFields(): array
    {
        return [
            'a date' => ['createdAt', 'not a date'],
            'a JSON array' => ['tags', '[not json'],
            'a backed enum' => ['status', 'archived'],
        ];
    }

    #[DataProvider('unconvertibleFields')]
    public function testAFieldThatCannotBeConvertedIsAModelError(string $field, mixed $value): void
    {
        $this->expectException(ModelException::class);
        $this->expectExceptionMessage(sprintf('The field "%s" cannot be converted: ', $field));

        Hydrator::hydrate(Product::class, [$field => $value] + self::PRODUCT);
    }

    public function testANullForATypedFieldIsAModelError(): void
    {
        $this->expectException(ModelException::class);
        $this->expectExceptionMessage(Post::class . ' cannot be built: ');

        Hydrator::hydrate(Post::class, ['id' => 1, 'title' => null]);
    }
}
