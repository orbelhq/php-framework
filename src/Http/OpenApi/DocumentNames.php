<?php

declare(strict_types=1);

namespace Orbel\Http\OpenApi;

use Orbel\Domain\ShortName;
use Orbel\Routing\Route;

/**
 * The names that the tools give to the code of a client. A new domain or a new address never changes one (H12).
 *
 * @internal
 */
final class DocumentNames
{
    private const string DOMAIN = '/\\\\(\w+)\\\\(?:Domain|Application|Infrastructure|EntryPoints)\\\\/';

    /** @var array<string, true> the ones of the operations, that the standard wants only once */
    private array $given = [];

    /** @param class-string $class */
    public static function ofClass(string $class): string
    {
        return self::domainOf($class) . ShortName::of($class);
    }

    /** @param class-string $class */
    private static function domainOf(string $class): string
    {
        return preg_match(self::DOMAIN, $class, $part) === 1 ? $part[1] : '';
    }

    /** The first word after the version, such as `orders`. */
    public static function ofGroup(Route $route): string
    {
        return preg_match('~\A/v\d+/([^/]+)~', $route->path, $part) === 1 ? $part[1] : '';
    }

    /** @return ?string null for a second address with the same name: the tools then read its address */
    public function ofOperation(Route $route): ?string
    {
        $action = (string) $route->action;
        $name = $route->actionMethod === 'run' ? ShortName::of($action) : ucfirst($route->actionMethod);
        $full = lcfirst((class_exists($action) || interface_exists($action) ? self::domainOf($action) : '') . $name);

        if (isset($this->given[$full])) {
            return null;
        }

        $this->given[$full] = true;

        return $full;
    }
}
