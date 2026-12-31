<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use ReflectionClass;

final readonly class Docblock
{
    /** A type can hold spaces between its brackets, such as `array<string, int>`. */
    private const string TYPE = '(?<type>[^\s<]*(?<inside><(?:[^<>]++|(?&inside))*>)?[^\s<]*)';

    public bool $isInternal;

    /** The sentences, before the first tag. */
    public string $text;

    /** @var list<string> */
    private array $tags;

    public function __construct(string|false $comment)
    {
        $lines = preg_replace('~^[ \t]*\*?[ \t]?~m', '', substr((string) $comment, 3, -2));
        $parts = explode("\n@", "\n" . trim((string) $lines));
        $parts = array_map(static fn(string $part): string => (string) preg_replace('~\s+~', ' ', trim($part)), $parts);

        $this->text = $parts[0];
        $this->tags = array_slice($parts, 1);
        $this->isInternal = array_any($this->tags, static fn(string $tag): bool => str_starts_with($tag, 'internal'));
    }

    /** @param class-string $class */
    public static function ofClass(string $class): self
    {
        return new self(new ReflectionClass($class)->getDocComment());
    }

    public function parameterType(string $name): ?string
    {
        foreach ($this->tags as $tag) {
            if (preg_match('~^param (?<type>.+?) (?:\.\.\.)?\$' . $name . '\b~', $tag, $found) === 1) {
                return $found['type'] ?? null;
            }
        }

        return null;
    }

    /** @return list<string> what a reader learns from the tags, after the sentences */
    public function notes(): array
    {
        $notes = [];

        foreach ($this->tags as $tag) {
            if (preg_match('~^param (?:.+?) (?:\.\.\.)?(\$\w+) (.+)~', $tag, $found) === 1) {
                $notes[] = "`{$found[1]}`: {$found[2]}.";
            } elseif (preg_match('~^return ' . self::TYPE . ' (?<note>.+)~', $tag, $found) === 1) {
                $notes[] = 'Gives ' . end($found) . '.';
            } elseif (preg_match('~^throws (\w+)(?: (.+))?~', $tag, $found) === 1) {
                $notes[] = "Throws `{$found[1]}`" . (isset($found[2]) ? " {$found[2]}." : '.');
            }
        }

        return $notes;
    }

    public function returnType(): ?string
    {
        $isReturn = static fn(string $tag): bool => str_starts_with($tag, 'return ');
        $return = array_find($this->tags, $isReturn);

        return $return !== null && preg_match('~^return ' . self::TYPE . '~', $return, $found) === 1
            ? $found['type'] ?? null
            : null;
    }

    /** @return array<string, string> the short names that the class gives to its types, as they stand in a signature */
    public function aliases(): array
    {
        $aliases = [];

        foreach ($this->tags as $tag) {
            if (preg_match('~^phpstan-type (\w+) (.+)~', $tag, $found) === 1) {
                $aliases["{$found[1]} \$"] = "{$found[2]} \$";
            }
        }

        return $aliases;
    }
}
