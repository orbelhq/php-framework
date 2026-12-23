<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use BackedEnum;
use DateTimeImmutable;
use InvalidArgumentException;
use Orbel\Validation\Params;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The type that a name of PHP asks for, such as `int` or the class of a property.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class TypeNames
{
    private const array TYPES = [
        'string' => TextType::class,
        'int' => IntegerType::class,
        'float' => NumberType::class,
        'bool' => BooleanType::class,
        DateTimeImmutable::class => DateTimeType::class,
        UploadedFileInterface::class => FileType::class,
    ];

    /**
     * @throws InvalidArgumentException when no input can have the type
     */
    public static function typeOf(string $name): ValueType
    {
        $type = self::TYPES[$name] ?? null;

        return match (true) {
            $type !== null => new $type(),
            is_subclass_of($name, BackedEnum::class) => new EnumType($name),
            is_subclass_of($name, Params::class) => new ParamsType($name),
            default => throw new InvalidArgumentException(sprintf(
                'A field cannot be of type "%s": use string, int, float, bool, DateTimeImmutable, a backed enum, an '
                . 'uploaded file, params, or an array with #[ListOf].',
                $name,
            )),
        };
    }
}
