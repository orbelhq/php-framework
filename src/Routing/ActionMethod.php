<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use LogicException;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\FileId;
use Orbel\Domain\ListOf;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/** @internal */
final readonly class ActionMethod
{
    /** @param class-string $action */
    private function __construct(public ReflectionMethod $method, public string $action) {}

    /** @param class-string $action */
    public static function of(string $action, string $method): self
    {
        if (!class_exists($action) && !interface_exists($action)) {
            throw new LogicException(
                "PHP does not find the class {$action}. "
                . 'Its file follows its name, and its first word is under "autoload" in composer.json (E1).',
            );
        }

        if (!method_exists($action, $method)) {
            throw new LogicException("{$action} has no method {$method}() (E1).");
        }

        return new self(new ReflectionMethod($action, $method), $action);
    }

    /** @return Closure(mixed...): (View|Page<View>|null) */
    public function on(object $action): Closure
    {
        return $this->closureOn($action);
    }

    /** @return Closure(mixed...): FileId */
    public function fileOn(object $action): Closure
    {
        return $this->closureOn($action);
    }

    private function closureOn(object $action): Closure
    {
        // The method of an interface has no body: the one of its implementation does.
        return new ReflectionMethod($action, $this->method->getName())->getClosure($action);
    }

    public function givesAPage(): bool
    {
        return $this->answers() === [Page::class];
    }

    public function givesNothing(): bool
    {
        return $this->answers() === ['void'];
    }

    /** Whether its answer can be missing, such as `?OrderView`. */
    public function canGiveNothing(): bool
    {
        return $this->method->getReturnType()?->allowsNull() === true;
    }

    /** @return list<class-string> as `views()`, or the identifier of the file that it gives */
    public function shown(): array
    {
        return $this->givesAFile() ? [FileId::class] : $this->views();
    }

    public function givesAFile(): bool
    {
        return $this->answers() === [FileId::class] && $this->method->getReturnType()?->allowsNull() === false;
    }

    /**
     * The documentation describes what an address answers, so its classes are known at the start.
     *
     * @return list<class-string<View>> several for `A|B`, and none for `void`
     */
    public function views(): array
    {
        if ($this->givesNothing()) {
            return [];
        }

        $types = $this->givesAPage() ? [$this->item()] : $this->answers();
        $views = array_values(array_filter(
            $types,
            static fn(string $type): bool => is_subclass_of($type, View::class),
        ));

        return $views !== [] && $views === $types ? $views : throw new LogicException(
            "{$this->name()} returns a class that extends View, a Page or void (E9).",
        );
    }

    public function name(): string
    {
        return "{$this->action}::{$this->method->getName()}()";
    }

    public function shape(): string
    {
        $shapes = [];

        foreach ($this->method->getParameters() as $parameter) {
            $shapes[] = "{$parameter->getType()} \${$parameter->getName()}";
        }

        return implode(', ', $shapes) . ': ' . implode('|', $this->answers());
    }

    private function item(): string
    {
        return $this->listed() ?? throw new LogicException(
            "{$this->name()} returns a Page. Say what it holds, such as #[ListOf(OrderView::class)] (E9).",
        );
    }

    /** @return ?string the class that `ListOf` names */
    public function listed(): ?string
    {
        return ($this->method->getAttributes(ListOf::class)[0] ?? null)?->newInstance()->type;
    }

    /** @return list<string> the types that it says */
    private function answers(): array
    {
        $type = $this->method->getReturnType();
        $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

        return array_values(array_map(
            static fn(?ReflectionType $one): string => $one instanceof ReflectionNamedType ? $one->getName() : '',
            $types,
        ));
    }
}
