<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Filesystem\Files;
use PhpToken;
use ReflectionClass;

/**
 * The classes that the `use` imports of a class's file name, to read a name of its docblocks as PHP reads it in its
 * code: `User` after `use App\Users\Domain\User;` is `App\Users\Domain\User`, and is a class of its namespace
 * without an import. Only the imports before the class count: the `use` of a trait or a closure is no import.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Imports
{
    /**
     * The tokens that end the imports of a file: the first `class`, `::class` included, `interface`, `trait` or `enum`.
     */
    private const array DECLARATIONS = [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM];

    /** The keywords of an import, read whatever their case. */
    private const array KEYWORDS = [T_USE, T_AS, T_FUNCTION, T_CONST];

    /**
     * @param array<string, string> $aliases the class of each alias, the alias in lower case
     */
    private function __construct(private string $namespace, private array $aliases) {}

    /**
     * @template T of object
     *
     * @param ReflectionClass<T> $class
     */
    public static function of(ReflectionClass $class): self
    {
        $file = $class->getFileName();
        $code = $file === false ? '' : Files::contents($file);

        return new self($class->getNamespaceName(), self::aliases(self::header($code)));
    }

    /**
     * The class that a name of the file means: a name that starts with `\` as it is written, a name whose first
     * segment is an alias from that alias, any other in the namespace of the file.
     */
    public function resolve(string $name): string
    {
        return str_starts_with($name, '\\') ? substr($name, 1) : $this->relative($name);
    }

    private function relative(string $name): string
    {
        $first = explode('\\', $name)[0];
        $alias = $this->aliases[strtolower($first)] ?? null;
        $inNamespace = ltrim($this->namespace . '\\' . $name, '\\');

        return $alias === null ? $inNamespace : $alias . substr($name, strlen($first));
    }

    /**
     * The code of the file before its class, without its comments and strings, such as `use A\{B,C as D};`: no
     * space around `{`, `}`, `,` and `;`.
     */
    private static function header(string $code): string
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code),
            static fn(PhpToken $token): bool => !$token->isIgnorable() && !$token->is(T_CONSTANT_ENCAPSED_STRING),
        ));
        $end = array_find_key($tokens, static fn(PhpToken $token): bool => $token->is(self::DECLARATIONS));
        $text = implode(' ', array_map(self::text(...), array_slice($tokens, 0, $end)));

        return (string) preg_replace('/ ?([{},;]) ?/', '$1', $text);
    }

    /**
     * The text of a token, a keyword of an import in lower case as PHP reads it whatever its case.
     */
    private static function text(PhpToken $token): string
    {
        return $token->is(self::KEYWORDS) ? strtolower($token->text) : $token->text;
    }

    /**
     * The classes of the `use` statements, those of `use function` and `use const` left out.
     *
     * @return array<string, string>
     */
    private static function aliases(string $header): array
    {
        preg_match_all('/\buse (?!function |const )([^;]+);/', $header, $statements);

        return array_merge([], ...array_map(self::statement(...), $statements[1]));
    }

    /**
     * The classes of one statement: `A\B`, `A\B as C,D`, or the group `A\{B,C as D}`.
     *
     * @return array<string, string>
     */
    private static function statement(string $statement): array
    {
        $group = preg_match('/(.+?) ?\\\\\{(.+)\}/', $statement, $parts) === 1;
        $prefix = $group ? $parts[1] . '\\' : '';
        $import = static fn(string $clause): array => self::import($prefix . $clause);

        return array_merge([], ...array_map($import, explode(',', rtrim($group ? $parts[2] : $statement, ','))));
    }

    /**
     * @return array<string, string> the class of the import, under its alias in lower case
     */
    private static function import(string $clause): array
    {
        $parts = explode(' as ', $clause);
        $class = ltrim($parts[0], '\\');

        return [strtolower($parts[1] ?? basename(str_replace('\\', '/', $class))) => $class];
    }
}
