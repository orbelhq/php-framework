<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use BackedEnum;
use Orbel\Validation\Place;
use Override;
use ReflectionEnum;

/**
 * A case of a backed enum, given by its value.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class EnumType implements ValueType
{
    private bool $isInteger;

    /**
     * @param class-string<BackedEnum> $enum
     */
    public function __construct(private string $enum)
    {
        $this->isInteger = (string) new ReflectionEnum($enum)->getBackingType() === 'int';
    }

    #[Override]
    public function read(mixed $value, Place $place): ?BackedEnum
    {
        $isWritten = $this->isInteger && $place->isText;
        $case = array_find(
            $this->enum::cases(),
            static fn(BackedEnum $case): bool => ($isWritten ? (string) $case->value : $case->value) === $value,
        );

        return $case ?? $place->refuse('must be one of: ' . implode(', ', $this->values()));
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => $this->isInteger ? 'integer' : 'string', 'enum' => $this->values()];
    }

    /**
     * @return list<int|string>
     */
    private function values(): array
    {
        return array_map(static fn(BackedEnum $case): int|string => $case->value, $this->enum::cases());
    }
}
