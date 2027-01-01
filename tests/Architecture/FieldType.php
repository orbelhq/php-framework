<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use ReflectionProperty;

final readonly class FieldType
{
    public static function text(ReflectionProperty $field): string
    {
        $constructor = $field->getDeclaringClass()->getConstructor();
        $comment = new Docblock($constructor?->getDocComment() ?? false);
        $type = $comment->parameterType($field->name) ?? self::short((string) $field->getType());

        return "`{$type} \${$field->name}`";
    }

    /** A field whose type is a class that no project uses is only for the core. */
    public static function isShown(ReflectionProperty $field): bool
    {
        $type = ltrim((string) $field->getType(), '?');

        $isOfTheCore = str_contains((string) $field->getDocComment(), '@internal');

        return !$isOfTheCore && (!str_starts_with($type, 'Orbel\\') || KernelPage::isShown($type));
    }

    /** `Page` for `Orbel\Application\Page`: the title of each class gives its full name. */
    public static function short(string $type): string
    {
        return (string) preg_replace('~\w+\\\\~', '', $type);
    }
}
