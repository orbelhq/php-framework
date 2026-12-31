<?php

declare(strict_types=1);

namespace Orbel\Files;

use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;

/** @internal */
final class AcceptedFiles
{
    /**
     * @param class-string $input
     * @return array<string, File> what each field that receives a file accepts, by field
     */
    public static function of(string $input): array
    {
        $class = new ReflectionClass($input);
        $accepted = [];

        foreach ($class->getConstructor()?->getParameters() ?? $class->getProperties() as $field) {
            $file = ($field->getAttributes(File::class)[0] ?? null)?->newInstance();
            $type = $field->getType();
            $receivesAFile = $type instanceof ReflectionNamedType && $type->getName() === UploadedFile::class;

            if ($receivesAFile !== ($file !== null)) {
                throw self::refusal($input, $field);
            }

            $accepted[$field->getName()] = $file;
        }

        return array_filter($accepted);
    }

    /** @param array<string, File> $accepted */
    public static function maxBytesOfForm(array $accepted, int $maxBytesOfTexts): int
    {
        return $maxBytesOfTexts + array_sum(array_column($accepted, 'maxBytes'));
    }

    /** @param class-string $input */
    private static function refusal(string $input, ReflectionParameter|ReflectionProperty $field): LogicException
    {
        return new LogicException(
            "{$input}::\${$field->getName()}: an UploadedFile and #[File] go together, such as "
            . "#[File(types: ['image/png'])] public UploadedFile \$photo (B7).",
        );
    }
}
