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

    /** The classes that the method of an action names in the controller, in the order of their names. */
    private const array CONTROLLER_USES = [
        'index' => [Page::class, Paginated::class, Input::class],
        'store' => [Input::class],
        'update' => [Input::class],
    ];

    /** The classes that the use case of an action names in the service, in the order of their names. */
    private const array SERVICE_USES = ['index' => [Page::class, Paginated::class]];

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
            '{{controllerUses}}' => self::uses($ordered, self::CONTROLLER_USES),
            '{{serviceUses}}' => self::uses($ordered, self::SERVICE_USES),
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
     * The imports of these actions, each once.
     *
     * @param array<string> $actions
     * @param array<string, list<class-string>> $uses
     */
    private static function uses(array $actions, array $uses): string
    {
        $classes = array_unique(array_merge([], ...array_values(array_intersect_key($uses, array_flip($actions)))));

        return implode('', array_map(static fn(string $class): string => "use {$class};\n", $classes));
    }
}
