<?php

declare(strict_types=1);

namespace Orbel\Persistence\Mapping;

/** @internal */
final class ColumnName
{
    public static function of(string $field): string
    {
        return strtolower((string) preg_replace('/(?<!\A)[A-Z]/', '_$0', $field));
    }

    /** @param class-string $class */
    public static function ofClass(string $class): string
    {
        return self::of((string) preg_replace('/\A.*\\\\|View\z/', '', $class));
    }
}
