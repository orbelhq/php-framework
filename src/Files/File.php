<?php

declare(strict_types=1);

namespace Orbel\Files;

use Attribute;
use LogicException;

/** What a field accepts: `#[File(types: ['application/pdf'], maxMegabytes: 5)]`, 50 at most. */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class File
{
    private const int BYTES_OF_A_MEGABYTE = 1_048_576;

    /** The one of `->maxBody()` (P22). */
    private const int MOST_MEGABYTES = 50;

    /** @internal */
    public int $maxBytes;

    /** @param non-empty-list<string> $types */
    public function __construct(public array $types, public int $maxMegabytes = 10)
    {
        if (!array_all($types, MediaType::isWellWritten(...)) || !self::isSize($maxMegabytes)) {
            throw new LogicException(
                "#[File] names types in small letters, such as 'image/png', and 1 to 50 megabytes (B7).",
            );
        }

        $this->maxBytes = $maxMegabytes * self::BYTES_OF_A_MEGABYTE;
    }

    private static function isSize(int $megabytes): bool
    {
        return $megabytes >= 1 && $megabytes <= self::MOST_MEGABYTES;
    }

    /**
     * @internal
     * @param string $announced what the caller says
     * @param string $found what the first bytes say
     */
    public function accepts(string $announced, string $found): bool
    {
        return in_array($announced, $this->types, true) && MediaType::isSameFormat($announced, $found);
    }
}
