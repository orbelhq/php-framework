<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Domain\Page;
use Orbel\Domain\Paginated;
use Orbel\Http\Input;

/**
 * The parts of a domain that each action writes: its route, the rules of its controller, its method, its use
 * case and its test, with only the classes that they name.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ActionStubs
{
    /** The actions of a domain, in the order of its files. */
    public const array ALL = ['index', 'show', 'store', 'update', 'destroy'];

    /** The actions whose controller holds a rules constant. */
    private const array RULES = ['index', 'store', 'update'];

    /** The actions whose route a generated test calls. */
    private const array TESTED = ['index', 'store'];

    /** The classes that the method and the use case of an action name. */
    private const array USES = [
        'index' => [Page::class, Paginated::class, Input::class],
        'store' => [Input::class],
        'update' => [Input::class],
    ];

    /**
     * The placeholders of the `routes`, `controller`, `service` and `domain-test` stubs for these actions.
     * The use case `find` is always there: the façade of the domain calls it.
     *
     * @param list<string> $actions such as `['index', 'store']`, in any order
     * @param array<string, string> $values the placeholders of the domain, such as `{{name}}`
     *
     * @return array<string, string>
     */
    public static function values(array $actions, array $values): array
    {
        $ordered = array_intersect(self::ALL, $actions);
        $cases = array_intersect(self::ALL, [...$ordered, 'show']);

        return [
            '{{routes}}' => self::part('routes', $ordered, $values, "\n"),
            '{{rules}}' => self::part('rules', array_intersect($ordered, self::RULES), $values, ''),
            '{{methods}}' => self::part('controller', $ordered, $values, ''),
            '{{useCases}}' => self::part('service', $cases, $values, ''),
            '{{tests}}' => self::part('tests', array_intersect($ordered, self::TESTED), $values, "\n"),
            '{{uses}}' => self::uses($ordered),
        ];
    }

    /**
     * @param array<string> $actions
     * @param array<string, string> $values
     */
    private static function part(string $part, array $actions, array $values, string $glue): string
    {
        $render = static fn(string $action): string => Stub::render($part . '/' . $action, $values);

        return implode($glue, array_map($render, $actions));
    }

    /**
     * The imports in the order of `USES`, which is that of their names.
     *
     * @param array<string> $actions
     */
    private static function uses(array $actions): string
    {
        $classes = array_unique(array_merge([], ...array_map(self::classesOf(...), $actions)));

        return implode('', array_map(static fn(string $class): string => "use {$class};\n", $classes));
    }

    /**
     * @return list<class-string>
     */
    private static function classesOf(string $action): array
    {
        return self::USES[$action] ?? [];
    }
}
