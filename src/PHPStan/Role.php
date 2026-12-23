<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Orbel\Data\Model;
use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * The role of a class in its domain, which its name says: `App\Users\UserService` is the `Service` of `App\Users`. A
 * class marked `#[Model]` is a `Model`; one of any other name has a file of its own, such as an enum, a query or the
 * client of another API, and no role.
 *
 * The namespace of a project is one word, such as `App`, and the next one is the domain.
 *
 * A rich domain is a folder of layers: the role of a class of `Domain`, `Application` or `Infrastructure` is its layer,
 * whatever its name. In `Http`, or in any other folder, the name still says it: `App\Orders\Http\OrderController`.
 */
final readonly class Role
{
    private const string NAME = '/^(?!(?:Orbel|Nyholm|Tests|Bootstrap)\\\\)(\w+\\\\\w+)\\\\'
        . '(?|(Domain|Application|Infrastructure)\\\\.+|(?:\w+\\\\)*\w*?'
        . '(Routes|Controller|Params|Response|Service|Module)|(Http)\\\\.+|(?:\w+\\\\)*\w+())\z/';

    private function __construct(public string $domain, public string $name) {}

    /**
     * The role of a class from its name; null out of a domain.
     */
    public static function of(string $class): ?self
    {
        return preg_match(self::NAME, $class, $match) === 1 ? new self($match[1], $match[2]) : null;
    }

    /**
     * The role of the first class that the nodes of a file declare; null when none is in a domain.
     *
     * @param array<Node> $nodes
     */
    public static function declaredIn(array $nodes): ?self
    {
        $class = new NodeFinder()->findFirstInstanceOf($nodes, Class_::class);
        $role = self::of((string) $class?->namespacedName);

        return $role?->name === '' && $class !== null && self::isModel($class)
            ? new self($role->domain, 'Model')
            : $role;
    }

    /**
     * Whether two roles are of one project: a class of a library may have the name of a role.
     */
    public function isBeside(self $other): bool
    {
        return strtok($this->domain, '\\') === strtok($other->domain, '\\');
    }

    private static function isModel(Class_ $class): bool
    {
        $names = new NodeFinder()->findInstanceOf($class->attrGroups, FullyQualified::class);

        return array_any($names, static fn(FullyQualified $name): bool => $name->toString() === Model::class);
    }
}
