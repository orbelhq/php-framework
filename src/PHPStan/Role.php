<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Orbel\Data\Model;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\NodeFinder;

/**
 * The role of a class in its domain, which its name says: `App\Users\UserService` is the `Service` of `App\Users`. A
 * class marked `#[Model]` is a `Model`; one of any other name has a file of its own, such as an enum, a query or the
 * client of another API, and no role.
 *
 * The namespace of a project is one word, such as `App`, and the next one is the domain.
 *
 * A rich domain is a folder of layers: the role of a class of `Domain`, `Application` or `Infrastructure` is its layer,
 * whatever its name. In `Interfaces`, or in any other folder, the name still says it, as that of
 * `App\Orders\Interfaces\OrderController`.
 */
final readonly class Role
{
    /** The namespaces that hold no domain. */
    private const string TECHNICAL = '(?:Orbel|Nyholm|Tests|Bootstrap)\\\\';

    private const string NAME = '/^(?!' . self::TECHNICAL . ')(\w+\\\\\w+)\\\\'
        . '(?|(Domain|Application|Infrastructure)\\\\.+|(?:\w+\\\\)*\w*?'
        . '(Routes|Controller|Params|Response|Service|Module|Jobs)|(Interfaces)\\\\.+|(?:\w+\\\\)*\w+())\z/';

    private function __construct(public string $domain, public string $name) {}

    /**
     * The role of a class from its name; null out of a domain.
     */
    public static function of(string $class): ?self
    {
        return preg_match(self::NAME, $class, $match) === 1 ? new self($match[1], $match[2]) : null;
    }

    /**
     * The role of a class, an interface, a trait or an enum; null out of a domain. The code of a trait runs in the
     * class that uses it, so that it is never the service of a domain.
     */
    public static function declaredBy(ClassLike $class): ?self
    {
        $role = self::of((string) $class->namespacedName);

        return match ($role?->name) {
            '' => self::isModel($class) ? new self($role->domain, 'Model') : $role,
            'Service' => $class instanceof Trait_ ? new self($role->domain, '') : $role,
            default => $role,
        };
    }

    /**
     * The role of a function, which its folder says alone: a layer, or none.
     */
    public static function ofFunction(string $name): ?self
    {
        return self::of(substr($name, 0, (int) strrpos($name, '\\')) . '\of');
    }

    /**
     * Whether a class is of the core, of the tests or of `bootstrap/`.
     */
    public static function isTechnical(string $class): bool
    {
        return preg_match('/^' . self::TECHNICAL . '/', $class) === 1;
    }

    /**
     * What the classes of the role may do with the tables.
     */
    public function reach(): Reach
    {
        return match ($this->name) {
            'Module' => Reach::Hands,
            'Service' => Reach::Opens,
            'Infrastructure', '' => Reach::Free,
            default => Reach::Closed,
        };
    }

    /**
     * @param array{string, string} $words its domain and its name
     */
    public static function in(array $words): self
    {
        return new self(...$words);
    }

    /**
     * Whether two roles are of one project: a class of a library may have the name of a role.
     */
    public function isBeside(self $other): bool
    {
        return strtok($this->domain, '\\') === strtok($other->domain, '\\');
    }

    private static function isModel(ClassLike $class): bool
    {
        $names = new NodeFinder()->findInstanceOf($class->attrGroups, FullyQualified::class);

        return array_any($names, static fn(FullyQualified $name): bool => $name->toString() === Model::class);
    }
}
