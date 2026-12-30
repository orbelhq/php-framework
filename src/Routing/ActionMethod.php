<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use LogicException;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\ListOf;
use ReflectionMethod;
use ReflectionNamedType;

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
        // The method of an interface has no body: the one of its implementation does.
        return new ReflectionMethod($action, $this->method->getName())->getClosure($action);
    }

    public function givesAPage(): bool
    {
        return $this->answers() === Page::class;
    }

    public function givesNothing(): bool
    {
        return $this->answers() === 'void';
    }

    /**
     * The documentation describes what an address answers, so its class is known at the start.
     *
     * @return class-string<View>
     */
    public function view(): string
    {
        $type = $this->givesAPage() ? $this->item() : $this->answers();

        return match (true) {
            is_subclass_of($type, View::class) => $type,
            $this->givesNothing() => View::class,
            default => throw new LogicException(
                "{$this->name()} returns a class that extends View, a Page or void (E9).",
            ),
        };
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

        return implode(', ', $shapes) . ': ' . $this->answers();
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

    private function answers(): string
    {
        $type = $this->method->getReturnType();

        return $type instanceof ReflectionNamedType ? $type->getName() : '';
    }
}
