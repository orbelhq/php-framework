<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use Orbel\PHPStan\VagueName;

/**
 * A field of a resource to write: the property of its params, of its model and of its response, and its column.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Property
{
    /** The schema of each word of the command line. */
    private const array WORDS = [
        'string' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
        'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 254],
        'url' => ['type' => 'string', 'format' => 'uri', 'maxLength' => 2048],
        'uuid' => ['type' => 'string', 'format' => 'uuid'],
        'date' => ['type' => 'string', 'format' => 'date'],
        'datetime' => ['type' => 'string', 'format' => 'date-time'],
        'integer' => ['type' => 'integer'],
        'number' => ['type' => 'number'],
        'boolean' => ['type' => 'boolean'],
    ];

    private const string NAME = '/^(?=.{1,40}\z)[a-z][a-z0-9]*(_[a-z0-9]+)*\z/';

    /**
     * @throws InvalidArgumentException when no property can have this name
     */
    public function __construct(public string $name, public PropertySchema $schema, public bool $isRequired = true)
    {
        $vague = VagueName::in($name);

        if (preg_match(self::NAME, $name) !== 1 || $name === 'id' || $vague !== []) {
            throw new InvalidArgumentException(sprintf(
                '%s is no name of a field: write it as price or in_stock, without a vague word; the id is given.',
                TerminalJson::encode($name),
            ));
        }
    }

    /**
     * The field of a command line: `price:number`.
     *
     * @throws InvalidArgumentException when it is not a name and a known type
     */
    public static function parse(string $text): self
    {
        [$name, $word] = [...explode(':', $text, 2), ''];
        $schema = self::WORDS[$word] ?? throw new InvalidArgumentException(sprintf(
            'Write the field %s as name:type, with %s.',
            TerminalJson::encode($text),
            implode(', ', array_keys(self::WORDS)),
        ));

        return new self($name, new PropertySchema($schema));
    }

    /**
     * The property of the params, with its rules; one that may be left out is null by default.
     */
    public function param(): string
    {
        $rules = $this->schema->rules();
        $attribute = $rules === [] ? '' : sprintf("    #[%s]\n", implode(', ', $rules));

        return $this->listType() . $attribute . $this->declaration($this->isRequired ? ';' : ' = null;');
    }

    /**
     * The property of the model, which only its own rules change.
     */
    public function stored(): string
    {
        return $this->listType() . "    #[Column]\n" . $this->declaration(';', 'public private(set)');
    }

    /**
     * The property of the response, whose contract names the type of the elements of a list.
     */
    public function shown(): string
    {
        $element = $this->schema->element;
        $attribute = $element === null ? '' : "    #[ListOf('{$element}')]\n";

        return $this->listType() . $attribute . $this->declaration(';');
    }

    /**
     * Whether a row may be stored without it.
     */
    public function isNullable(): bool
    {
        return !$this->isRequired || $this->schema->isNullable;
    }

    private function declaration(string $end, string $scope = 'public'): string
    {
        $type = ($this->isNullable() ? '?' : '') . $this->schema->type;

        return "    {$scope} {$type} \${$this->name}{$end}\n";
    }

    private function listType(): string
    {
        $null = $this->isNullable() ? '|null' : '';

        return $this->schema->element === null ? '' : "    /** @var list<{$this->schema->element}>{$null} */\n";
    }
}
