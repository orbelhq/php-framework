<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\FilledProperties;
use Orbel\Tests\Fixtures\OptionalLog;
use Orbel\Tests\Fixtures\Shop\Books\Book;
use Orbel\Tests\Fixtures\Shop\Books\BookResponse;
use Orbel\Tests\Fixtures\Shop\Books\CreateBookParams;
use PHPStan\Testing\PHPStanTestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class FilledPropertiesTest extends PHPStanTestCase
{
    /**
     * @param class-string $class
     */
    #[TestWith([Book::class, 'title', true])]
    #[TestWith([BookResponse::class, 'title', true])]
    #[TestWith([CreateBookParams::class, 'title', true])]
    #[TestWith([OptionalLog::class, 'log', false])]
    public function testOrbelWritesThePropertiesOfAModelOfParamsAndOfAResponse(
        string $class,
        string $name,
        bool $isFilled,
    ): void {
        $property = self::createReflectionProvider()->getClass($class)->getNativeProperty($name);
        $extension = new FilledProperties();

        self::assertSame([false, $isFilled, $isFilled], [
            $extension->isAlwaysRead($property, $name),
            $extension->isAlwaysWritten($property, $name),
            $extension->isInitialized($property, $name),
        ]);
    }
}
