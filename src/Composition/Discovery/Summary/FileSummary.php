<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

use Orbel\Files\File;

/**
 * One file that an address receives, and its largest size.
 *
 * @internal
 */
final readonly class FileSummary
{
    private function __construct(public string $field, public int $maxMegabytes) {}

    /**
     * @param array<string, File> $files by field
     * @return list<self>
     */
    public static function listOf(array $files): array
    {
        $summary = static fn(string $field, File $file): self => new self($field, $file->maxMegabytes);

        return array_map($summary, array_keys($files), $files);
    }
}
