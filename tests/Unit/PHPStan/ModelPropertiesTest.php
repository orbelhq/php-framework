<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\Fixtures\PHPStan\Models\Crate;
use Orbel\Fixtures\PHPStan\Models\Shelf;
use Orbel\PHPStan\ModelProperties;
use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Testing\PHPStanTestCase;

final class ModelPropertiesTest extends PHPStanTestCase
{
    public function testThePropertiesOfAModelAreWrittenAndInitializedByTheHydrator(): void
    {
        $id = self::property(Shelf::class);

        self::assertSame([false, true, true], self::answers($id));
    }

    public function testThePropertiesOfAnotherClassAreLeftToPhpStan(): void
    {
        self::assertSame([false, false, false], self::answers(self::property(Crate::class)));
    }

    /**
     * @param class-string $class
     */
    private static function property(string $class): ExtendedPropertyReflection
    {
        return self::createReflectionProvider()->getClass($class)->getNativeProperty('id');
    }

    /**
     * @return list<bool> whether the property is always read, always written, and initialized
     */
    private static function answers(ExtendedPropertyReflection $property): array
    {
        $extension = new ModelProperties();

        return [
            $extension->isAlwaysRead($property, 'id'),
            $extension->isAlwaysWritten($property, 'id'),
            $extension->isInitialized($property, 'id'),
        ];
    }
}
