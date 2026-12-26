<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;

/**
 * A part of a file that has one role: a class, an interface, a trait, an enum, a function, or the rest of the file.
 */
final readonly class CodeUnit
{
    /**
     * @param string $name that of a class, that of a function followed by `()`, or an empty string for the rest
     * @param array{int, int} $lines the first one and the last one
     * @param list<string> $fills the classes and the interfaces that it extends or implements
     * @param bool $isPort whether others implement it
     */
    public function __construct(
        public string $name,
        public ?Role $role,
        public array $lines,
        public array $fills = [],
        public bool $isPort = false,
    ) {}

    /**
     * The parts of a file, the rest of it last.
     *
     * @param array<Node> $nodes
     *
     * @return list<self>
     */
    public static function in(array $nodes): array
    {
        $finder = new NodeFinder();
        $classes = array_filter($finder->findInstanceOf($nodes, ClassLike::class), self::isNamed(...));
        $functions = $finder->findInstanceOf($nodes, Function_::class);
        $namespace = (string) $finder->findFirstInstanceOf($nodes, Namespace_::class)?->name;

        return [
            ...array_values(array_map(self::ofClass(...), $classes)),
            ...array_values(array_map(self::ofFunction(...), $functions)),
            new self('', Role::ofFunction($namespace . '\file'), [0, PHP_INT_MAX]),
        ];
    }

    public function holds(int $line): bool
    {
        return $line >= $this->lines[0] && $line <= $this->lines[1];
    }

    private static function isNamed(ClassLike $class): bool
    {
        return $class->name !== null;
    }

    private static function ofClass(ClassLike $class): self
    {
        $isPort = $class instanceof Interface_ || ($class instanceof Class_ && $class->isAbstract());

        return new self(
            (string) $class->namespacedName,
            Role::declaredBy($class),
            self::linesOf($class),
            self::filledBy($class),
            $isPort,
        );
    }

    private static function ofFunction(Function_ $function): self
    {
        $name = (string) $function->namespacedName;

        return new self($name . '()', Role::ofFunction($name), self::linesOf($function));
    }

    /**
     * @return array{int, int}
     */
    private static function linesOf(Node $node): array
    {
        return [$node->getStartLine(), $node->getEndLine()];
    }

    /**
     * @return list<string>
     */
    private static function filledBy(ClassLike $class): array
    {
        $names = match (true) {
            $class instanceof Class_ => [$class->extends, ...$class->implements],
            $class instanceof Interface_ => $class->extends,
            $class instanceof Enum_ => $class->implements,
            default => [],
        };

        return array_values(array_map(strval(...), array_filter($names)));
    }
}
