<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\ObjectType;

/**
 * Reads the classes of each value that the code holds, even in an array or beside `false`, for {@see TablesRule}: a
 * table that a service, a container or a property gives has no name in the file. Each one comes with the place where
 * its code ends.
 *
 * @phpstan-type Held array{string, int, string, bool, bool, int}
 *
 * @implements Collector<Expr, list<Held>>
 */
final readonly class HeldCollector implements Collector
{
    public function __construct(private string $project, private DatabaseClasses $databases) {}

    #[Override]
    public function getNodeType(): string
    {
        return Expr::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): ?array
    {
        if (Role::isTechnical($scope->getNamespace() . '\\') || self::isLeftOut($node)) {
            return null;
        }

        $classes = self::reaching($scope->getType($node)->getReferencedClasses());
        $held = array_map(static fn(string $class): array => [$class, false], $classes);
        $called = array_map(static fn(string $class): array => [$class, true], self::calledBy($node, $scope));
        $place = [$this->fileOf($scope), $node->getStartLine()];
        $end = $node->getEndFilePos();
        $uses = array_map(fn(array $use): array
            => [...$place, $use[0], $this->databases->has($use[0]), $use[1], $end], [...$called, ...$held]);

        return $uses === [] ? null : $uses;
    }

    /**
     * Whether the code of the expression is read by itself, as in a function or in an array, or is `$this`.
     */
    private static function isLeftOut(Expr $node): bool
    {
        return $node instanceof FunctionLike || $node instanceof Array_
            || ($node instanceof Variable && $node->name === 'this');
    }

    /**
     * The file that holds the code: that of the trait, for the code of a trait.
     */
    private function fileOf(Scope $scope): string
    {
        $file = $scope->getTraitReflection()?->getFileName() ?? $scope->getFile();

        return substr($file, strlen($this->project) + 1);
    }

    /**
     * The classes of the value whose method or property the code uses. A database only gives its replica, which is one
     * too.
     *
     * @return list<string>
     */
    private static function calledBy(Expr $node, Scope $scope): array
    {
        return match (true) {
            $node instanceof StaticCall => self::hiddenBy($node, $scope),
            $node instanceof MethodCall, $node instanceof NullsafeMethodCall => self::isReplica($node->name)
                ? []
                : self::reaching($scope->getType($node->var)->getObjectClassNames()),
            $node instanceof PropertyFetch, $node instanceof NullsafePropertyFetch => self::reaching(
                $scope->getType($node->var)->getObjectClassNames(),
            ),
            default => [],
        };
    }

    private static function isReplica(Node $name): bool
    {
        return $name instanceof Identifier && $name->toLowerString() === 'replica';
    }

    /**
     * The class of a static call, unless the call gives a value of it: a constructor of another name.
     *
     * @return list<string>
     */
    private static function hiddenBy(StaticCall $call, Scope $scope): array
    {
        $class = $call->class instanceof Name
            ? new ObjectType($scope->resolveName($call->class))
            : $scope->getType($call->class)->getObjectTypeOrClassStringObjectType();
        $result = $scope->getType($call);
        $isBuilt = $result->getObjectClassNames() !== [] && $result->isSuperTypeOf($class)->yes();

        return $isBuilt ? [] : self::reaching($class->getObjectClassNames());
    }

    /**
     * The classes but for those of the core that reach no table.
     *
     * @param array<string> $classes
     *
     * @return list<string>
     */
    private static function reaching(array $classes): array
    {
        return array_values(array_filter($classes, static fn(string $class): bool
            => Storage::gives($class) || !Role::isTechnical($class)));
    }
}
