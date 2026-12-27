<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

/**
 * What leads to the tables: a class or a function of its own that opens them, all that uses it, and the ports that it
 * fills, through any number of files. A service leads nowhere: it is the way in.
 */
final readonly class Leads
{
    /**
     * @param array<string, CodePart> $parts by name
     * @param array<string, bool> $names whether each one opens the tables, or is only a port on them
     */
    private function __construct(private array $parts, private array $names) {}

    /**
     * @param list<CodePart> $parts
     */
    public static function among(array $parts): self
    {
        $byName = array_column(array_map(static fn(CodePart $part): array
            => [$part->unit->name, $part], $parts), 1, 0);
        $leads = new self($byName, []);

        do {
            $known = $leads->size();
            $leads = $leads->grown();
        } while ($leads->size() > $known);

        return $leads;
    }

    /**
     * The part that a name leads to the tables through, null for any other name.
     */
    public function of(string $name): ?CodePart
    {
        return isset($this->names[$name]) ? $this->parts[$name] : null;
    }

    /**
     * How much is known: a step more adds a name, or finds that a port opens the tables too.
     */
    private function size(): int
    {
        return count($this->names) + count(array_filter($this->names));
    }

    /**
     * With what one step more finds.
     */
    private function grown(): self
    {
        $openers = array_fill_keys(array_keys(array_filter($this->parts, $this->reaches(...))), true);
        $names = $openers + $this->names;
        $filled = array_map(static fn(CodePart $part): array
            => $part->unit->fills, array_values(array_intersect_key($this->parts, $names)));
        $ports = array_filter(array_merge(...$filled), $this->isPort(...));

        return new self($this->parts, $names + array_fill_keys($ports, false));
    }

    private function reaches(CodePart $part): bool
    {
        return $part->reach === Reach::Free && array_any($part->uses, fn(CodeUse $use): bool
            => $use->isStorage || ($use->name !== $part->unit->name && $this->leadsFrom($part, $use->name)));
    }

    /**
     * Whether the part reaches the tables by the name. One that fills a port opens nothing by that alone: another
     * adapter of this port may.
     */
    private function leadsFrom(CodePart $part, string $name): bool
    {
        $isOpener = $this->names[$name] ?? null;

        return $isOpener === true || ($isOpener === false && !in_array($name, $part->unit->fills, true));
    }

    /**
     * Whether the name is one that others implement, in a layer `Domain` or without a role.
     */
    private function isPort(string $name): bool
    {
        $part = $this->parts[$name] ?? null;

        return $part !== null && $part->unit->isPort && ($part->reach === Reach::Free || $part->isIn('Domain'));
    }
}
