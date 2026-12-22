<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Imports;

// use Orbel\Tests\Fixtures\Ghost;
use Closure;
use Orbel\Http\{Page, Resource as Base};
use Orbel\Tests\Fixtures as Shared;
use Orbel\Tests\Fixtures\Note;
use Orbel\Tests\Fixtures\User as Author;

/**
 * The imports that the tests of Imports read once the style of the code has written them: a group, aliases, an
 * alias of a namespace and a commented import, then the use of a trait and of a closure.
 */
final class Imported
{
    use Stamped;

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return \array_map(static fn(string $name): string => $name . \PHP_EOL, [Page::class, Base::class, Note::class]);
    }

    public function author(): Closure
    {
        $prefix = Shared\User::class;

        return static fn(): string => $prefix . Author::class;
    }
}
