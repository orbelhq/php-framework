<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use Orbel\Data\Plural;
use Orbel\PHPStan\VagueName;

/**
 * The names that the code of a resource takes from the name of its model: `ProductLine`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ResourceNames
{
    /** What to write, said with each refusal. */
    private const string EXAMPLE = 'orbel make resource Product name:string';

    /** The most characters of a model, its words joined by dashes: every line then holds in 120 columns. */
    private const int LONGEST = 24;

    /** The words that PHP keeps for itself, which no class can be named. */
    private const array RESERVED = [
        'abstract', 'and', 'array', 'as', 'bool', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const',
        'continue', 'declare', 'default', 'die', 'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor',
        'endforeach', 'endif', 'endswitch', 'endwhile', 'eval', 'exit', 'extends', 'false', 'final', 'finally',
        'float', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include', 'instanceof',
        'insteadof', 'int', 'interface', 'isset', 'iterable', 'list', 'match', 'mixed', 'namespace', 'never', 'new',
        'null', 'object', 'or', 'parent', 'print', 'private', 'protected', 'public', 'readonly', 'require', 'return',
        'self', 'static', 'string', 'switch', 'this', 'throw', 'trait', 'true', 'try', 'unset', 'use', 'var', 'void',
        'while', 'xor', 'yield',
    ];

    /** The classes that the code of a resource imports beside its model. */
    private const array IMPORTED = [
        'closure', 'column', 'created', 'datetimeimmutable', 'entities', 'entity', 'generatedvalue', 'group', 'id',
        'lockmode', 'model', 'notfoundexception', 'page', 'pagerequest', 'params', 'precondition', 'response', 'route',
        'testcase',
    ];

    /** The folder and the namespace of its domain: `ProductLines`. */
    public string $plural;

    /** Its path in a URL: `product-lines`. */
    public string $path;

    /** Its table: `product_lines`. */
    public string $table;

    /** One, in a sentence: `a product line`. */
    public string $one;

    /** Several, in a sentence: `product lines`. */
    public string $many;

    private function __construct(public string $model)
    {
        $word = Plural::words($model, ' ');
        $this->plural = Plural::of($model);
        $this->path = Plural::route($model);
        $this->table = Plural::table($model);
        $this->one = (in_array($word[0], ['a', 'e', 'i', 'o'], true) ? 'an ' : 'a ') . $word;
        $this->many = Plural::words($this->plural, ' ');
    }

    /**
     * @throws InvalidArgumentException when no class can have the name of the model, or when it is vague
     */
    public static function of(string $model): self
    {
        $isWritten = preg_match('/^([A-Z][a-z0-9]+)+\z/', $model) === 1;

        if (!$isWritten || strlen(Plural::words($model, '-')) > self::LONGEST) {
            throw self::refused($model, sprintf('is not in PascalCase, or has over %d characters', self::LONGEST));
        }

        $names = array_map(strtolower(...), [$model, Plural::of($model)]);

        if (array_intersect($names, [...self::RESERVED, ...self::IMPORTED]) !== []) {
            throw self::refused($model, 'is a word of PHP or of the framework');
        }

        return VagueName::in($model) === []
            ? new self($model)
            : throw self::refused($model, 'is vague: name what it holds');
    }

    /**
     * The names of the resource that a path serves: those of `ProductLine` for `product-lines`.
     *
     * @throws InvalidArgumentException when the path is not the plural of a model
     */
    public static function ofPath(string $path): self
    {
        $names = self::of(str_replace(' ', '', ucwords(strtr(Plural::singular($path), '-', ' '))));

        return $names->path === $path
            ? $names
            : throw self::refused($path, 'is not the plural of a model, such as product-lines');
    }

    private static function refused(string $name, string $reason): InvalidArgumentException
    {
        return new InvalidArgumentException(
            sprintf('The name %s %s: %s', TerminalJson::encode($name), $reason, self::EXAMPLE),
        );
    }
}
