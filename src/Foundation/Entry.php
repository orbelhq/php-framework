<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Routing\Group;
use Orbel\Routing\Route;

/**
 * What a domain serves from a version on: `UserRoutes` from the first one, `UserV2Routes` from the second one. The
 * module of a domain, `OrderModule`, binds its ports and gives its routes.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Entry
{
    private const string NAME = '/\G\w+?(?:V(\d+))?(Routes|Module)\z/';

    private const string ROUTES = '%s needs public static function all(): array, which gives its routes.';

    private const string MODULE = '%s needs public static function routes(Application $app): array, which gives its '
        . 'routes.';

    private const string MISSING = 'The file of %s does not declare this class: check its namespace and its name.';

    private function __construct(public string $class, public string $kind, public int $version) {}

    /**
     * The entry that a class of `src/` is, by its name; null for any other class.
     *
     * @throws LogicException when its version is none: its routes would be missing without a word
     */
    public static function of(string $class): ?self
    {
        if (preg_match(self::NAME, $class, $match, PREG_UNMATCHED_AS_NULL, (int) strrpos($class, '\\') + 1) !== 1) {
            return null;
        }

        return in_array($match[1], ['0', '1'], true) || str_starts_with((string) $match[1], '0')
            ? throw new LogicException(sprintf('%s has no version: write V2, or none for the first one.', $class))
            : new self($class, $match[2], (int) ($match[1] ?? 1));
    }

    /**
     * @return list<Route|Group>
     *
     * @throws LogicException when the class does not give its routes
     */
    public function routes(Application $app): array
    {
        $given = $this->isModule() ? self::given($this->class, 'routes', $app) : self::given($this->class, 'all');
        $routes = is_array($given) ? array_filter($given, self::isRoute(...)) : [];

        return $routes === $given
            ? array_values($routes)
            : throw new LogicException(sprintf($this->isModule() ? self::MODULE : self::ROUTES, $this->class));
    }

    /**
     * The entry that answers when a domain has two for a version: its module, which gives the routes itself.
     *
     * @throws LogicException when both are of one kind: one would hide the other
     */
    public function over(?self $other): self
    {
        if ($other?->kind === $this->kind) {
            $message = '%s and %s are both of version %d: a domain has one entry for each version.';

            throw new LogicException(sprintf($message, $other->class, $this->class, $this->version));
        }

        return $other === null || $this->isModule() ? $this : $other;
    }

    private function isModule(): bool
    {
        return $this->kind === 'Module';
    }

    /**
     * What a function of the class gives, null without the function.
     *
     * @throws LogicException when its file has another class
     */
    private static function given(string $class, string $function, Application ...$app): mixed
    {
        if (!class_exists($class)) {
            throw new LogicException(sprintf(self::MISSING, $class));
        }

        $give = [$class, $function];

        return is_callable($give) ? $give(...$app) : null;
    }

    /**
     * @phpstan-assert-if-true Route|Group $given
     */
    private static function isRoute(mixed $given): bool
    {
        return $given instanceof Route || $given instanceof Group;
    }
}
