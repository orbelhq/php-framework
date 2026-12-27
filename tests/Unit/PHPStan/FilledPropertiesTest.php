<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use App\Books\Book;
use App\Books\BookResponse;
use App\Books\CreateBookParams;
use Orbel\PHPStan\FilledProperties;
use Orbel\Tests\Fixtures\OptionalLog;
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
