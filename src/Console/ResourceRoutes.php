<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Data\Plural;
use Orbel\Validation\Rule;

/**
 * The `use` line of the controller and the five routes of a domain, written like the skeleton's, for
 * `make:resource` and `make:api`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ResourceRoutes
{
    /**
     * @param string $path such as `/order_items`
     */
    private function __construct(private string $name, private string $path) {}

    /**
     * @param array<string, string> $rules field => validation rules of the creation
     * @param ?string $path such as `/order_items`, by default the plural of the model in kebab-case: `/order-items`
     *
     * @return array{string, string}
     */
    public static function of(string $name, array $rules, ?string $path = null): array
    {
        $routes = new self($name, $path ?? '/' . Plural::route($name));

        return [sprintf('use App\\%s\\Interface\\%sController;', Plural::of($name), $name), $routes->code($rules)];
    }

    /**
     * @param array<string, string> $rules
     */
    private function code(array $rules): string
    {
        $one = Plural::words($this->name, ' ');
        $article = in_array($one[0], ['a', 'e', 'i', 'o'], true) ? 'an' : 'a';

        return implode("\n\n", [
            $this->route('get', '', 'index', 'List the ' . Plural::of($one)) . self::export(Rule::filters($rules)),
            $this->route('get', '/{id}', 'show', "Show {$article} {$one}") . ';',
            $this->route('post', '', 'store', "Create {$article} {$one}") . self::export($rules),
            $this->route('patch', '/{id}', 'update', "Change {$article} {$one}") . self::export(Rule::optional($rules)),
            $this->route('delete', '/{id}', 'destroy', "Delete {$article} {$one}") . ';',
        ]);
    }

    private function route(string $method, string $suffix, string $action, string $summary): string
    {
        return sprintf(
            "    \$router->%s('%s', [%sController::class, '%s'])\n        ->summary('%s')",
            $method,
            $this->path . $suffix,
            $this->name,
            $action,
            $summary,
        );
    }

    /**
     * The `->rules()` of a route, on one line when it fits in 120 characters.
     *
     * @param array<string, string> $rules
     */
    private static function export(array $rules): string
    {
        if ($rules === []) {
            return ';';
        }

        $entry = static fn(string $field, string $rule): string
            => var_export($field, true) . ' => ' . var_export($rule, true);
        $entries = array_map($entry, array_keys($rules), $rules);
        $line = '        ->rules([' . implode(', ', $entries) . ']);';
        $lines = "        ->rules([\n            " . implode(",\n            ", $entries) . ",\n        ]);";

        return "\n" . (strlen($line) <= 120 ? $line : $lines);
    }
}
