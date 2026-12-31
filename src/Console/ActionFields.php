<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use Orbel\Application\ActionMethod;
use Orbel\Validation\Fault;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\NamedArguments;
use Orbel\Validation\Reader\TypeReader;

/**
 * Reads the fields of an action, written as `name=value`.
 *
 * @internal
 */
final readonly class ActionFields
{
    private function __construct(private NamedArguments $fields) {}

    /** @param int $maxPage the most items that a page can hold */
    public static function of(ActionMethod $method, int $maxPage): self
    {
        return new self(NamedArguments::of($method, new TypeReader(true, $maxPage)));
    }

    /**
     * @param array<string> $sent by name
     * @return list<mixed> what the action receives after its caller
     */
    public function read(array $sent): array
    {
        $faults = new Faults();
        $arguments = $this->fields->read($sent, new FieldPath($faults));

        return $faults->all === [] ? $arguments : throw self::refusal($faults);
    }

    /**
     * @param list<string> $words
     * @return array<string> by name
     */
    public static function sent(array $words): array
    {
        $sent = [];

        foreach ($words as $word) {
            if (preg_match('/\A([^=]+)=(.*)\z/s', $word, $part) !== 1) {
                throw new InvalidArgumentException(
                    "\"{$word}\" is not a field. Write its name, =, then its value, such as text=hello (L26).",
                );
            }

            [, $name, $value] = $part;

            if (isset($sent[$name])) {
                throw new InvalidArgumentException("{$name} is written twice. Keep one of its values (L26).");
            }

            $sent[$name] = $value;
        }

        return $sent;
    }

    private static function refusal(Faults $faults): InvalidArgumentException
    {
        return new InvalidArgumentException(implode("\n", array_map(self::sentence(...), $faults->all)));
    }

    private static function sentence(Fault $fault): string
    {
        return $fault->field === '' ? $fault->message : "{$fault->field}: {$fault->message}";
    }
}
