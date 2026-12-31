<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use Attribute;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Throwable;

/** What the page of the core says of one class. */
final readonly class ClassEntry
{
    /** @var ReflectionClass<object> */
    private ReflectionClass $class;

    private Docblock $comment;

    public function __construct(string $class)
    {
        if (!class_exists($class) && !interface_exists($class)) {
            throw new InvalidArgumentException("There is no class {$class}.");
        }

        $this->class = new ReflectionClass($class);
        $this->comment = new Docblock($this->class->getDocComment());
    }

    public function text(): string
    {
        $lines = [
            "### `{$this->class->name}`{$this->kind()}\n",
            ...($this->comment->text === '' ? [] : ["{$this->comment->text}\n"]),
            ...array_map($this->line(...), $this->methods()),
            ...$this->fields(),
        ];

        return rtrim(implode("\n", $lines)) . "\n";
    }

    private function kind(): string
    {
        $parent = $this->class->getParentClass();

        return match (true) {
            $this->isAttribute() => ', an attribute',
            $this->class->isInterface() => ', an interface',
            $this->class->isAbstract() => ', to extend',
            $this->class->implementsInterface(Throwable::class) => ', an error',
            $parent !== false && KernelPage::isShown($parent->name) => ", extends `{$parent->getShortName()}`",
            default => '',
        };
    }

    private function isAttribute(): bool
    {
        return $this->class->getAttributes(Attribute::class) !== [];
    }

    /** @return list<ReflectionMethod> */
    private function methods(): array
    {
        $visible = ReflectionMethod::IS_PUBLIC | ($this->class->isAbstract() ? ReflectionMethod::IS_PROTECTED : 0);

        return array_values(array_filter($this->class->getMethods($visible), $this->isShown(...)));
    }

    private function isShown(ReflectionMethod $method): bool
    {
        $isMagic = str_starts_with($method->name, '__') && !$method->isConstructor();

        return !$isMagic
            && $this->isWrittenHere($method->class)
            && !new Docblock($method->getDocComment())->isInternal
            && !($method->isConstructor() && $this->class->implementsInterface(Throwable::class));
    }

    /** What comes from a class that has its own lines in the page is not repeated. */
    private function isWrittenHere(string $class): bool
    {
        return $class === $this->class->name || (str_starts_with($class, 'Orbel\\') && !KernelPage::isShown($class));
    }

    private function line(ReflectionMethod $method): string
    {
        $comment = new Docblock($method->getDocComment());
        $sentences = ltrim(implode(' ', [$comment->text, ...$comment->notes()]));

        $signature = strtr(new Signature($method, $comment)->text(), $this->comment->aliases());

        return rtrim("- `{$signature}` {$sentences}");
    }

    /** @return list<string> */
    private function fields(): array
    {
        if ($this->isAttribute() || $this->isOneLineOfAProject()) {
            return [];
        }

        $fields = array_filter(
            $this->class->getProperties(ReflectionProperty::IS_PUBLIC),
            fn(ReflectionProperty $field): bool => $this->isWrittenHere($field->class) && FieldType::isShown($field),
        );

        return $fields === [] ? [] : ['- Fields: ' . implode(', ', array_map(FieldType::text(...), $fields)) . '.'];
    }

    /** Such as `Route::get(…)->public()`: only the core reads its fields. */
    private function isOneLineOfAProject(): bool
    {
        $isStart = fn(ReflectionMethod $method): bool => $method->isStatic()
            && (string) $method->getReturnType() === $this->class->name;

        return !($this->class->getConstructor()?->isPublic() ?? false) && array_any($this->methods(), $isStart);
    }
}
