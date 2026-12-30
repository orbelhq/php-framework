<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

final readonly class Manifest
{
    /** @param array<mixed> $content */
    private function __construct(public array $content) {}

    /** @param string $file such as `src/Decimal/composer.json` */
    public static function read(string $file): self
    {
        $text = (string) file_get_contents(__DIR__ . "/../../{$file}");

        return new self((array) json_decode($text, true, flags: JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    public function requirements(): array
    {
        $required = $this->content['require'] ?? [];

        return is_array($required) ? array_map(strval(...), array_keys($required)) : [];
    }
}
