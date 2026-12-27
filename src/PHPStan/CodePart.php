<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use PhpParser\Node;

/**
 * A unit of a file in its place in the project, with what it uses.
 *
 * @phpstan-type Packed array{string, string, ?array{string, string}, array{int, int}, list<string>, bool, string,
 *     list<array{string, int, bool}>}
 */
final readonly class CodePart
{
    /** The folder of the namespace `Bootstrap\Middleware`, in any case. */
    private const string MIDDLEWARE = '#^bootstrap/middleware/#i';

    private const string STARTS = '#^(?:bootstrap|public)/#';

    /** What only the code that answers the requests uses. */
    private const string ANSWERS = '/^(?:Psr\\\\Http\\\\(?:Server\\\\|Message\\\\ServerRequestInterface\z)'
        . '|Orbel\\\\(?:Routing\\\\|Http\\\\(?!HttpException\z)))/i';

    /**
     * @param string $file its path from the folder of the project
     * @param list<CodeUse> $uses
     */
    public function __construct(
        public CodeUnit $unit,
        public string $file,
        public Reach $reach,
        public array $uses,
    ) {}

    /**
     * The parts of a file. A name is in the first one that holds its line.
     *
     * @param array<Node> $nodes
     *
     * @return list<self>
     */
    public static function in(string $file, array $nodes): array
    {
        $units = CodeUnit::in($nodes);
        $uses = self::shared($units, CodeUses::in($nodes));

        return array_map(static fn(CodeUnit $unit, array $its): self
            => new self($unit, $file, self::reach($unit, $file, $its), $its), $units, $uses);
    }

    /**
     * The parts of a file with the values that they hold too.
     *
     * @param list<self> $parts
     * @param list<CodeUse> $held
     *
     * @return list<self>
     */
    public static function holding(array $parts, array $held): array
    {
        $uses = self::shared(array_column($parts, 'unit'), $held);

        return array_map(static fn(self $part, array $its): self
            => new self($part->unit, $part->file, $part->reach, [...$part->uses, ...$its]), $parts, $uses);
    }

    /**
     * The uses that each unit has, by the order of the units.
     *
     * @param list<CodeUnit> $units those of a file
     * @param list<CodeUse> $uses
     *
     * @return list<list<CodeUse>>
     */
    private static function shared(array $units, array $uses): array
    {
        $shared = array_fill(0, count($units), []);

        foreach ($uses as $use) {
            $shared[(int) array_find_key($units, static fn(CodeUnit $unit): bool => $unit->holds($use->line))][] = $use;
        }

        return $shared;
    }

    /**
     * The part in values that a worker of PHPStan gives to another one.
     *
     * @return Packed
     */
    public function packed(): array
    {
        $unit = $this->unit;
        $role = $unit->role === null ? null : [$unit->role->domain, $unit->role->name];
        $uses = array_map(static fn(CodeUse $use): array => [$use->name, $use->line, $use->isStorage], $this->uses);

        return [$unit->name, $this->file, $role, $unit->lines, $unit->fills, $unit->isPort, $this->reach->value, $uses];
    }

    /**
     * @param Packed $packed
     */
    public static function unpacked(array $packed): self
    {
        [$name, $file, $role, $lines, $fills, $isPort, $reach, $uses] = $packed;
        $unit = new CodeUnit($name, $role === null ? null : Role::in($role), $lines, $fills, $isPort);
        $uses = array_map(static fn(array $use): CodeUse => new CodeUse(...$use), $uses);

        return new self($unit, $file, Reach::from($reach), $uses);
    }

    /**
     * Its domain, or an empty string.
     */
    public function domain(): string
    {
        return $this->unit->role->domain ?? '';
    }

    public function isIn(string $layer): bool
    {
        return $this->unit->role?->name === $layer;
    }

    /**
     * Whether it answers the requests: it calls the service, or a use case.
     */
    public function answers(): bool
    {
        return $this->reach === Reach::Closed
            && !in_array($this->unit->role?->name, ['Model', 'Domain', 'Application'], true);
    }

    /**
     * Whether it is a middleware of `bootstrap/`, which is technical.
     */
    public function isMiddleware(): bool
    {
        return preg_match(self::MIDDLEWARE, $this->file) === 1;
    }

    /**
     * Whether it is out of the domains, and no file of `bootstrap/` nor a seed.
     */
    public function isShared(): bool
    {
        return $this->unit->role === null && in_array($this->reach, [Reach::Unheld, Reach::Free], true);
    }

    /**
     * Whether it starts the API: it binds what every domain asks for.
     */
    public function starts(): bool
    {
        return $this->reach === Reach::Hands && $this->unit->role === null;
    }

    /**
     * @param list<CodeUse> $uses
     */
    private static function reach(CodeUnit $unit, string $file, array $uses): Reach
    {
        return match (true) {
            preg_match(self::MIDDLEWARE, $file) === 1 => Reach::Closed,
            preg_match(self::STARTS, $file) === 1 => Reach::Hands,
            str_starts_with($file, 'database/') => Reach::Opens,
            default => self::inSource($unit, $file, $uses),
        };
    }

    /**
     * @param list<CodeUse> $uses
     */
    private static function inSource(CodeUnit $unit, string $file, array $uses): Reach
    {
        if ($unit->role === null) {
            return str_starts_with($file, 'src/') && !Role::isTechnical($unit->name) ? Reach::Free : Reach::Unheld;
        }

        return self::isServed($unit->role, $uses) ? Reach::Closed : $unit->role->reach();
    }

    /**
     * Whether a class without a name of a role answers a request.
     *
     * @param list<CodeUse> $uses
     */
    private static function isServed(Role $role, array $uses): bool
    {
        $answers = static fn(CodeUse $use): bool => preg_match(self::ANSWERS, $use->name) === 1;

        return $role->name === '' && array_any($uses, $answers);
    }
}
