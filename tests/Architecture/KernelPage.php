<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use Orbel\Domain\Error\DomainError;
use Orbel\Jobs\DeclaredJob;
use Orbel\Persistence\Isolation;
use Orbel\Routing\RouteBounds;
use Orbel\Routing\RouteIsolation;

/** The page `ai/kernel.md`, written from the code: all that a project can use, one line for each method. */
final readonly class KernelPage
{
    public const string FILE = __DIR__ . '/../../ai/kernel.md';

    private const string INTRODUCTION = <<<'MARKDOWN'
        # What the core gives

        Written from the code of the core: you do not need to open `vendor/`. Search for a word, such as `Password`.
        `->` is called on an object, `::` on the class. `T` is the class that you give.
        MARKDOWN;

    /** Public only for the classes that extend or use them: their methods are shown there. */
    private const array SHOWN_ELSEWHERE = [
        DeclaredJob::class, DomainError::class, Isolation::class, RouteBounds::class, RouteIsolation::class,
    ];

    public static function text(): string
    {
        $sections = [];

        foreach (Component::all() as $component) {
            $classes = array_filter($component->classes(), self::isShown(...));
            sort($classes);

            if ($classes !== []) {
                $sections[] = self::section($component->name, $classes);
            }
        }

        return self::INTRODUCTION . "\n\n" . implode("\n", $sections);
    }

    public static function isShown(string $class): bool
    {
        return class_exists($class) || interface_exists($class)
            ? !in_array($class, self::SHOWN_ELSEWHERE, true) && !Docblock::ofClass($class)->isInternal
            : false;
    }

    /** @param array<string> $classes */
    private static function section(string $name, array $classes): string
    {
        $entries = array_map(static fn(string $class): string => new ClassEntry($class)->text(), $classes);

        return "## {$name}\n\n" . implode("\n", $entries);
    }
}
