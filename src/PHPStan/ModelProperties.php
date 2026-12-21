<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PHPStan\Reflection\PropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

/**
 * Tells PHPStan that the properties of a model (a class marked `#[Orbel\Data\Model]`) are written and initialized:
 * the hydrator sets them by reflection, without a constructor.
 */
final readonly class ModelProperties implements ReadWritePropertiesExtension
{
    private const string MODEL = 'Orbel\Data\Model';

    #[Override]
    public function isAlwaysRead(PropertyReflection $property, string $propertyName): bool
    {
        return false;
    }

    #[Override]
    public function isAlwaysWritten(PropertyReflection $property, string $propertyName): bool
    {
        return self::isModel($property);
    }

    #[Override]
    public function isInitialized(PropertyReflection $property, string $propertyName): bool
    {
        return self::isModel($property);
    }

    private static function isModel(PropertyReflection $property): bool
    {
        return $property->getDeclaringClass()->getNativeReflection()->getAttributes(self::MODEL) !== [];
    }
}
