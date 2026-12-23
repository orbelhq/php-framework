<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Psr\Http\Message\UploadedFileInterface;

/**
 * The size that {@see Min} and {@see Max} compare, with its unit in a message.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Size
{
    private const int BYTES_PER_KILOBYTE = 1024;

    /** The end of the keyword of JSON Schema that bounds a type. */
    private const array KEYWORDS = [
        'string' => 'Length', 'array' => 'Items', 'integer' => 'imum', 'number' => 'imum',
    ];

    private function __construct(public int|float $amount, public string $unit) {}

    public static function of(mixed $value): self
    {
        return match (true) {
            is_string($value) => new self(mb_strlen($value), 'characters'),
            is_array($value) => new self(count($value), 'items'),
            $value instanceof UploadedFileInterface
                => new self((int) ceil((int) $value->getSize() / self::BYTES_PER_KILOBYTE), 'KB'),
            default => new self(is_numeric($value) ? $value + 0 : 0, ''),
        };
    }

    /**
     * The bound of a type in JSON Schema, such as `['maxLength' => 80]`, or the words that say it for a `file`, which
     * has no keyword.
     *
     * @param 'min'|'max' $bound
     *
     * @return array<string, int|float|string>
     */
    public static function keyword(string $bound, string $type, int|float $limit): array
    {
        if ($type === 'file') {
            return ['description' => sprintf('At %s %s KB.', $bound === 'max' ? 'most' : 'least', $limit)];
        }

        return isset(self::KEYWORDS[$type]) ? [$bound . self::KEYWORDS[$type] => $limit] : [];
    }
}
