<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

/**
 * The file of `EntryPoints` that holds the lines of a package.
 *
 * @internal
 */
final readonly class DeclaredFile
{
    /** @param string $name its path, for the person who corrects it */
    public function __construct(public string $name) {}

    public function run(): void
    {
        (static fn(string $file): mixed => require $file)($this->name);
    }
}
