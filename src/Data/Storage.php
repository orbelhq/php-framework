<?php

declare(strict_types=1);

namespace Orbel\Data;

/**
 * The project's storage folder. Each table is a JSON file in `data/`: `users` is `data/users.json`.
 */
final readonly class Storage
{
    public function __construct(private string $path) {}

    public function table(string $name): JsonTable
    {
        return new JsonTable(sprintf('%s/data/%s.json', $this->path, $name));
    }
}
