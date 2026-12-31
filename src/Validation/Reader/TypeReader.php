<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use BackedEnum;
use DateTimeImmutable;
use LogicException;
use Orbel\Application\PageRequest;
use Orbel\Decimal\Decimal;
use Orbel\Domain\AggregateRoot;
use Orbel\Domain\Identifier;
use Orbel\Domain\ListOf;
use Orbel\Domain\ValueObject;
use Orbel\Validation\Between;
use Orbel\Validation\Field;
use Orbel\Validation\Limits;
use Orbel\Validation\Schema\FieldNotes;
use Orbel\Validation\Sender;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;

/** @internal */
final class TypeReader
{
    /** @var array<class-string, true> the classes in progress, to refuse one that holds itself */
    private array $open = [];

    /**
     * @param bool $isText whether the values come from an address, that only holds texts
     * @param array<string, string> $elsewhere the header or the part of the address that holds a field, by field
     * @param array<class-string, ValueReader> $others for the classes that this folder does not know
     */
    public function __construct(
        private readonly bool $isText = false,
        private readonly int $maxPage = PageRequest::MAX,
        private readonly array $elsewhere = [],
        public readonly Sender $sender = Sender::Caller,
        private readonly array $others = [],
    ) {}

    public static function ofAService(): self
    {
        return new self(sender: Sender::Service);
    }

    /** @param class-string $class of the last parameter of an action */
    public function input(string $class): ObjectReader
    {
        return $class === PageRequest::class ? $this->pageRequest() : $this->object($class);
    }

    /** @param class-string $class */
    public function object(string $class): ObjectReader
    {
        $about = new ReflectionClass($class);

        if (isset($this->open[$class]) || !$about->isInstantiable() || $about->isSubclassOf(AggregateRoot::class)) {
            throw new LogicException(
                "{$class} cannot be received. "
                . 'Write a final class with its fields, that is not an aggregate and does not hold itself (E6).',
            );
        }

        $this->open[$class] = true;
        $fields = [];
        $parts = [];

        $received = $about->getConstructor()?->getParameters();

        foreach ($received ?? $about->getProperties(ReflectionProperty::IS_PUBLIC) as $parameter) {
            if (self::type($parameter) === PageRequest::class) {
                $parts[$parameter->getName()] = $this->pageRequest();
            } else {
                $fields[$this->nameElsewhere($parameter) ?? $parameter->getName()] = $this->field($parameter);
            }
        }

        unset($this->open[$class]);

        return new ObjectReader($about, $fields, $parts, $this->sender);
    }

    private function pageRequest(): ObjectReader
    {
        $usual = min(new PageRequest()->limit, $this->maxPage);
        $limit = $this->sent(new NumberReader(new Between(1, $this->maxPage)));

        return new ObjectReader(new ReflectionClass(PageRequest::class), [
            'limit' => new Field('limit', $limit, false, ['default' => $usual], $usual),
            'cursor' => new Field('cursor', new TextReader(), false),
        ]);
    }

    private function nameElsewhere(ReflectionParameter|ReflectionProperty $parameter): ?string
    {
        return count($this->open) === 1 ? $this->elsewhere[$parameter->getName()] ?? null : null;
    }

    public function field(ReflectionParameter|ReflectionProperty $parameter): Field
    {
        if ($parameter instanceof ReflectionProperty && ($parameter->isStatic() || $parameter->isVirtual())) {
            throw new LogicException(
                self::name($parameter) . ' is static or computed: nobody can send it. Write a plain field (E6).',
            );
        }

        $isOptional = $parameter instanceof ReflectionProperty
            ? $parameter->hasDefaultValue()
            : $parameter->isDefaultValueAvailable();

        if (!$isOptional && $parameter->getType()?->allowsNull() === true) {
            throw new LogicException(
                self::name($parameter) . ' can be missing. Write its default, such as = null (E7).',
            );
        }

        $reader = $this->nameElsewhere($parameter) === null ? $this : clone($this, ['isText' => true]);

        // An example is written with its type, also where the caller sends a text.
        $typed = fn(): ValueReader => (clone($this, ['isText' => false]))->value($parameter);
        $notes = FieldNotes::of($parameter, $typed, self::name($parameter));

        return new Field($parameter->getName(), $reader->value($parameter), !$isOptional, $notes);
    }

    public function value(ReflectionParameter|ReflectionProperty $parameter): ValueReader
    {
        $value = $this->ofType($parameter);

        if ($this->isText && ($value instanceof ListReader || $value instanceof ObjectReader)) {
            throw new LogicException(self::name($parameter) . ' has several values. Only a JSON body holds them (E2).');
        }

        return $value;
    }

    private function ofType(ReflectionParameter|ReflectionProperty $parameter): ValueReader
    {
        $name = self::type($parameter);
        $limits = Limits::of($parameter, self::name($parameter));

        return match (true) {
            $name === 'string' => self::text($limits),
            $name === 'int' => $this->sent(new NumberReader(...array_filter([$limits->between]))),
            $name === 'bool' => $this->sent(new BooleanReader()),
            $name === 'array' => new ListReader(
                $this->item($parameter),
                $limits->length ?? $this->sender->listLength(),
            ),
            class_exists($name) => $this->ofClass($name, self::name($parameter)),
            default => throw new LogicException(
                self::name($parameter) . ' has a type that a caller cannot send. '
                . 'Write a text, an int, a bool, a list, a time, an enum or a class. '
                . 'A number with a point is a Decimal (C25).',
            ),
        };
    }

    private static function type(ReflectionParameter|ReflectionProperty $parameter): string
    {
        $type = $parameter->getType();

        return $type instanceof ReflectionNamedType ? $type->getName() : '';
    }

    private function item(ReflectionParameter|ReflectionProperty $parameter): ValueReader
    {
        $list = ($parameter->getAttributes(ListOf::class)[0] ?? null)?->newInstance();

        if ($list === null || !class_exists($list->type)) {
            throw new LogicException(
                self::name($parameter) . ' is a list. Say its class, such as #[ListOf(PhoneNumber::class)] (E6).',
            );
        }

        return $this->ofClass($list->type, self::name($parameter));
    }

    /** @param class-string $class */
    private function ofClass(string $class, string $field): ValueReader
    {
        return $this->others[$class] ?? match (true) {
            $class === DateTimeImmutable::class => new DateTimeReader(),
            is_subclass_of($class, BackedEnum::class) => $this->choice($class::cases()),
            new ReflectionClass($class)->isInternal() => throw new LogicException(
                "{$field} is a {$class}, that PHP builds. Receive a DateTimeImmutable, a Decimal or your class (E6).",
            ),
            $class === Decimal::class => new ValueObjectReader(
                new ReflectionClass($class),
                new Field('value', $this->sender->digits(), true),
            ),
            is_subclass_of($class, Identifier::class) => new ValueObjectReader(
                new ReflectionClass($class),
                new Field('value', new TextReader(), true),
            ),
            is_subclass_of($class, ValueObject::class) => $this->valueObject($class),
            default => $this->object($class),
        };
    }

    /** @param list<BackedEnum> $cases */
    private function choice(array $cases): ValueReader
    {
        $reader = new ChoiceReader($cases);

        return is_int(array_first($cases)?->value) ? $this->sent($reader) : $reader;
    }

    /** @param class-string<ValueObject> $class */
    private function valueObject(string $class): ValueReader
    {
        $object = $this->object($class);

        $only = count($object->fields) === 1 ? array_first($object->fields) : null;

        return $only === null ? $object : new ValueObjectReader(new ReflectionClass($class), $only);
    }

    private function sent(ValueReader $value): ValueReader
    {
        return $this->isText ? new FromText($value) : $value;
    }

    private static function text(Limits $limits): ValueReader
    {
        return $limits->choice === null
            ? new TextReader(...array_filter([$limits->length]))
            : new ChoiceReader($limits->choice->texts);
    }

    private static function name(ReflectionParameter|ReflectionProperty $parameter): string
    {
        return $parameter->getDeclaringClass()?->getName() . '::$' . $parameter->getName();
    }
}
