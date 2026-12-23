<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Orbel\Data\Model;
use Orbel\Http\Response;
use Orbel\Validation\Params;
use Override;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\PropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

/**
 * Tells PHPStan that Orbel fills the properties of a model, of params and of a response, without a constructor.
 */
final readonly class FilledProperties implements ReadWritePropertiesExtension
{
    #[Override]
    public function isAlwaysRead(PropertyReflection $property, string $propertyName): bool
    {
        return false;
    }

    #[Override]
    public function isAlwaysWritten(PropertyReflection $property, string $propertyName): bool
    {
        return self::isFilled($property->getDeclaringClass());
    }

    #[Override]
    public function isInitialized(PropertyReflection $property, string $propertyName): bool
    {
        return self::isFilled($property->getDeclaringClass());
    }

    private static function isFilled(ClassReflection $class): bool
    {
        return $class->is(Params::class)
            || $class->is(Response::class)
            || $class->getNativeReflection()->getAttributes(Model::class) !== [];
    }
}
