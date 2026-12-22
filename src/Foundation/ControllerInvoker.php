<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Container\Container;
use Orbel\Domain\Page;
use Orbel\Http\HttpException;
use Orbel\Http\Input;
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
        $input = $this->validator->validate($fields, $match->route->rules, self::id($match));
        $context = self::context($match, $request, $input);
        $handler = $match->route->handler;

        return $handler instanceof Closure
            ? $handler(...$this->arguments(new ReflectionFunction($handler), $match->parameters, $context))
            : $this->callController($handler, $match->parameters, $context);
    }

    /**
     * The integer `id` of the path, which the `unique` rule ignores on an update.
     */
    private static function id(RouteMatch $match): ?int
    {
        $id = $match->parameters['id'] ?? null;

        return is_int($id) ? $id : null;
    }

    /**
     * The objects a controller may ask by class: the input, the request, the match, and the request attributes
     * named after their class, such as the `Session` of `RequireSession`.
     *
     * @return array<mixed>
     */
    private static function context(RouteMatch $match, ServerRequestInterface $request, Input $input): array
    {
        $attributes = array_filter(
            $request->getAttributes(),
            static fn(mixed $value, int|string $name): bool => is_object($value) && is_a($value, (string) $name),
            ARRAY_FILTER_USE_BOTH,
        );

        return [Input::class => $input, ServerRequestInterface::class => $request, RouteMatch::class => $match]
            + $attributes;
    }

    /**
     * @param array{class-string, string} $handler
     * @param array<string, int|string> $parameters
     * @param array<mixed> $context
     */
    private function callController(array $handler, array $parameters, array $context): mixed
    {
        [$class, $method] = $handler;
        $controller = $this->controller($class);
        $reflection = new ReflectionMethod($controller, $method);

        return $reflection->invokeArgs($controller, $this->arguments($reflection, $parameters, $context));
    }

    /**
     * @param class-string $class
     */
    private function controller(string $class): object
    {
        $controller = $this->container->get($class);

        return is_object($controller)
            ? $controller
            : throw new LogicException(sprintf('Controller "%s" is not an object.', $class));
    }

    /**
     * @param array<string, int|string> $parameters
     * @param array<mixed> $context
     *
     * @return list<mixed>
     */
    private function arguments(ReflectionFunctionAbstract $function, array $parameters, array $context): array
    {
        return array_map(
            fn(ReflectionParameter $parameter): mixed => $this->argument($parameter, $parameters, $context),
            $function->getParameters(),
        );
    }

    /**
     * A path parameter of the same name, else an object of the context, a `Page`, a service or the default value.
     *
     * @param array<string, int|string> $parameters
     * @param array<mixed> $context objects keyed by class name
     */
    private function argument(ReflectionParameter $parameter, array $parameters, array $context): mixed
    {
        $name = $parameter->getName();

        return array_key_exists($name, $parameters) ? $parameters[$name] : $this->typed($parameter, $context);
    }

    /**
     * @param array<mixed> $context
     */
    private function typed(ReflectionParameter $parameter, array $context): mixed
    {
        $type = $parameter->getType();
        $typeName = $type instanceof ReflectionNamedType ? $type->getName() : '';

        return $context[$typeName] ?? $this->built($parameter, $typeName, $context);
    }

    /**
     * @param array<mixed> $context
     */
    private function built(ReflectionParameter $parameter, string $typeName, array $context): mixed
    {
        return self::page($typeName, $context[ServerRequestInterface::class] ?? null) ?? $this->service($parameter);
    }

    private static function page(string $typeName, mixed $request): ?Page
    {
        return $typeName === Page::class && $request instanceof ServerRequestInterface
            ? self::pageOf($request)
            : null;
    }

    /**
     * @throws HttpException 400 when the query asks for a page that cannot be
     */
    private static function pageOf(ServerRequestInterface $request): Page
    {
        try {
            return Page::fromQuery($request->getQueryParams());
        } catch (InvalidArgumentException $error) {
            throw new HttpException(400, $error->getMessage())->causedBy($error);
        }
    }

    private function service(ReflectionParameter $parameter): mixed
    {
        $service = $this->container->serviceOf($parameter);

        return $service === '' ? self::defaultValue($parameter) : $this->container->get($service);
    }

    private static function defaultValue(ReflectionParameter $parameter): mixed
    {
        return $parameter->isDefaultValueAvailable()
            ? $parameter->getDefaultValue()
            : throw new LogicException(
                sprintf('Cannot provide parameter $%s to the controller.', $parameter->getName()),
            );
    }
}
