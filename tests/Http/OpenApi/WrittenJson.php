<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use Orbel\Application\Json;
use PHPUnit\Framework\Assert;

/** What a tool finds in a document. */
final readonly class WrittenJson
{
    /** @param array<mixed> $content */
    private function __construct(private array $content) {}

    public static function of(mixed $value): self
    {
        return self::read(json_encode($value, JSON_THROW_ON_ERROR));
    }

    public static function read(string $text): self
    {
        $content = json_decode($text, true, flags: JSON_THROW_ON_ERROR);
        Assert::assertIsArray($content);

        return new self($content);
    }

    /** @return mixed null when nothing is written there */
    public function at(int|string ...$path): mixed
    {
        $part = $this->content;

        foreach ($path as $name) {
            $part = is_array($part) ? $part[$name] ?? null : null;
        }

        return $part;
    }

    public function textAt(int|string ...$path): string
    {
        return Json::text($this->at(...$path));
    }

    /** @return list<int|string> */
    public function namesAt(int|string ...$path): array
    {
        $part = $this->at(...$path);

        return is_array($part) ? array_keys($part) : [];
    }
}
