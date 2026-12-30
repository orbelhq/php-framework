<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\ActionSignature;
use Orbel\Validation\Fault;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\ObjectReader;
use Orbel\Validation\TypeReader;
use Orbel\Validation\ValueReader;

/**
 * Reads the fields of an action, written as `name=value`.
 *
 * @internal
 */
final readonly class ActionFields
{
    /**
     * @param array<string, ValueReader> $values the parameters that hold one value, by name
     * @param ?ObjectReader $input the fields of the last parameter
     */
    private function __construct(private array $values, private ?ObjectReader $input) {}

    /** @param int $maxPage the most items that a page can hold */
    public static function of(ActionMethod $method, int $maxPage): self
    {
        $signature = ActionSignature::withoutAddress($method);
        $texts = new TypeReader(true, $maxPage);

        return new self(
            array_map($texts->value(...), $signature->address),
            $signature->hasInput() ? $texts->input($signature->input) : null,
        );
    }

    /**
     * @param list<string> $words
     * @return list<mixed> what the action receives after its caller
     */
    public function read(array $words): array
    {
        $faults = new Faults();
        $path = new FieldPath($faults);
        $sent = self::sent($words);
        $arguments = $this->values($sent, $path);
        $others = array_diff_key($sent, $this->values);

        if ($this->input !== null) {
            $arguments[] = $this->input->read((object) $others, $path);
        } else {
            self::refuseUnknown($others, $path);
        }

        return $faults->all === [] ? $arguments : throw self::refusal($faults);
    }

    /**
     * @param list<string> $words
     * @return array<string> by name
     */
    private static function sent(array $words): array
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

    /**
     * @param array<string> $sent
     * @return list<mixed>
     */
    private function values(array $sent, FieldPath $path): array
    {
        $values = [];

        foreach ($this->values as $name => $reader) {
            if (isset($sent[$name])) {
                $values[] = $reader->read($sent[$name], $path->in($name));
            } else {
                $path->in($name)->refuse('required', 'is required');
            }
        }

        return $values;
    }

    /** @param array<string> $others */
    private static function refuseUnknown(array $others, FieldPath $path): void
    {
        foreach (array_keys($others) as $name) {
            $path->in($name)->refuse(Fault::UNKNOWN_FIELD, 'is not known');
        }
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
