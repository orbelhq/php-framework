<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use LogicException;
use Orbel\Container\Container;
use Orbel\Http\Input;
use Orbel\Http\Page;
use Orbel\Routing\RouteMatch;
use Orbel\Validation\Validator;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Calls a controller with typed route parameters, the validated input and injected services.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ControllerInvoker
{
    public function __construct(private Container $container, private Validator $validator) {}

    /**
     * @param array<mixed> $fields the query or the JSON body
     */
    public function invoke(RouteMatch $match, ServerRequestInterface $request, array $fields): mixed
    {
        $id = $match->parameters['id'] ?? null;
        $input = $this->validator->validate($fields, $match->route->rules, is_int($id) ? $id : null);
        $handler = $match->route->handler;

        if ($handler instanceof Closure) {
            $function = new ReflectionFunction($handler);

            return $handler(...$this->arguments($function, $match, $request, $input));
        }

        [$class, $method] = $handler;
        $controller = $this->container->get($class);

        if (!is_object($controller)) {
            throw new LogicException(sprintf('Controller "%s" is not an object.', $class));
        }

        $reflection = new ReflectionMethod($controller, $method);

        return $reflection->invokeArgs($controller, $this->arguments($reflection, $match, $request, $input));
    }

    /**
     * @return list<mixed>
     */
    private function arguments(
        ReflectionFunctionAbstract $function,
        RouteMatch $match,
        ServerRequestInterface $request,
        Input $input,
    ): array {
        $context = [Input::class => $input, ServerRequestInterface::class => $request, RouteMatch::class => $match];

        foreach ($request->getAttributes() as $name => $value) {
            if (is_object($value) && is_a($value, (string) $name)) {
                $context[$name] ??= $value;
            }
        }

        return array_map(
            fn(ReflectionParameter $parameter): mixed => $this->argument($parameter, $match->parameters, $context),
            $function->getParameters(),
        );
    }

    /**
     * @param array<string, int|string> $parameters
     * @param array<object> $context objects keyed by class name
     */
    private function argument(ReflectionParameter $parameter, array $parameters, array $context): mixed
    {
        if (array_key_exists($parameter->getName(), $parameters)) {
            return $parameters[$parameter->getName()];
        }

        $type = $parameter->getType();
        $typeName = $type instanceof ReflectionNamedType ? $type->getName() : '';

        if (isset($context[$typeName])) {
            return $context[$typeName];
        }

        $request = $context[ServerRequestInterface::class] ?? null;

        if ($typeName === Page::class && $request instanceof ServerRequestInterface) {
            return Page::fromRequest($request);
        }

        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            return $this->container->get($typeName);
        }

        return $this->defaultValue($parameter);
    }

    private function defaultValue(ReflectionParameter $parameter): mixed
    {
        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        throw new LogicException(sprintf('Cannot provide parameter $%s to the controller.', $parameter->getName()));
    }
}
