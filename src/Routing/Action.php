<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Data\Model;
use Orbel\Data\Page;
use Orbel\Data\PageRequest;
use Orbel\Http\Accepted;
use Orbel\Http\Created;
use Orbel\Http\Precondition;
use Orbel\Http\Response;
use Orbel\Validation\Field;
use Orbel\Validation\Params;
use Orbel\Validation\ParamsReader;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionClass;
use ReflectionException;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * The handler of a route, read once at the start of the API: what each of its parameters takes from a request, and what
 * it answers. A type that no request can give stops the start.
 *
 * A FrankenPHP worker pays for this reading once. PHP-FPM starts the API again for each request, and reads every route
 * each time: its cost follows the number of routes.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Action
{
    /** The answers that hold a response, which their type cannot say. */
    private const array HOLDERS = [Page::class, Created::class, Accepted::class];

    /** @var list<Segment> the parts of the path */
    public array $segments;

    /** The reader of the params that the handler names, if any. */
    public ?ParamsReader $params;

    public bool $isPaginated;

    /** Whether the handler checks `If-Match`. */
    public bool $takesPrecondition;

    /** Whether it is a write whose handler does not check `If-Match`. */
    public bool $ignoresCondition;

    /** @var list<string> the controller, and the types that the handler takes from the container or a middleware */
    public array $services;

    /** The type that the handler says it returns, such as `App\Users\UserResponse`, or an empty text. */
    public string $answer;

    /** @var list<Closure(Call): mixed> how each parameter of the handler gets its value */
    private array $arguments;

    /**
     * @param ContainerInterface $container gives the controller and the services that the handler names
     *
     * @throws InvalidArgumentException when the handler and the path do not fit
     */
    public function __construct(private Route $route, private ContainerInterface $container)
    {
        $handler = self::reflect($route);
        $parameters = $handler->getParameters();
        $this->segments = self::segments($route->path);
        $types = array_map(static fn(ReflectionParameter $one): string => self::typeName($one->getType()), $parameters);
        $this->params = self::reader($types);
        $this->isPaginated = in_array(PageRequest::class, $types, true);
        $this->takesPrecondition = in_array(Precondition::class, $types, true);
        $this->ignoresCondition = $route->method !== 'GET' && !$this->takesPrecondition;
        $this->services = self::services($route, $types);
        $this->answer = self::typeName($handler->getReturnType());
        $this->arguments = array_map($this->argument(...), $parameters);
        $this->check();
    }

    /**
     * @throws InvalidArgumentException when the route says less than its handler reads or answers
     */
    private function check(): void
    {
        $this->checkParams();
        RequiredHeaders::check($this->route, $this->takesPrecondition);
        $this->checkAnswer();
    }

    /**
     * Runs the handler with the values of a request.
     *
     * @throws LogicException when it takes a condition that it does not compare
     */
    public function run(Call $call): mixed
    {
        $values = array_map(static fn(Closure $read): mixed => $read($call), $this->arguments);
        $answer = $this->call($values);
        $condition = array_find($values, static fn(mixed $value): bool => $value instanceof Precondition);

        if ($condition instanceof Precondition) {
            $condition->requireCompared();
        }

        return $answer;
    }

    /**
     * @param list<mixed> $values
     */
    private function call(array $values): mixed
    {
        if ($this->route->handler instanceof Closure) {
            return ($this->route->handler)(...$values);
        }

        [$class, $method] = $this->route->handler;
        $handler = [$this->container->get($class), $method];
        assert(is_callable($handler), 'The method is public: it was checked at the start.');

        return $handler(...$values);
    }

    /**
     * The response that the answer holds: the one it is, or the one that the route says of a page, a creation or a work
     * accepted.
     *
     * @return class-string<Response<covariant object>>|null
     */
    public function response(): ?string
    {
        return is_subclass_of($this->answer, Response::class) ? $this->answer : $this->route->returns;
    }

    /**
     * @throws InvalidArgumentException when the handler is not a public method of its class
     */
    private static function reflect(Route $route): ReflectionFunctionAbstract
    {
        try {
            $handler = $route->handler instanceof Closure
                ? new ReflectionFunction($route->handler)
                : new ReflectionMethod(...$route->handler);
        } catch (ReflectionException $error) {
            throw new InvalidArgumentException($error->getMessage(), 0, $error);
        }

        return $handler instanceof ReflectionFunction || $handler->isPublic()
            ? $handler
            : throw new InvalidArgumentException(sprintf('%s is not public.', $route->handlerName()));
    }

    /**
     * @return list<Segment>
     */
    private static function segments(string $path): array
    {
        return $path === '' ? [] : array_map(Segment::parse(...), explode('/', substr($path, 1)));
    }

    /**
     * @param list<string> $types
     */
    private static function reader(array $types): ?ParamsReader
    {
        $class = array_find($types, static fn(string $name): bool => is_subclass_of($name, Params::class));

        return $class === null ? null : new ParamsReader($class);
    }

    /**
     * @param list<string> $types
     *
     * @return list<string>
     */
    private static function services(Route $route, array $types): array
    {
        $isService = static fn(string $type): bool => (class_exists($type) || interface_exists($type))
            && !(is_subclass_of($type, Params::class) || $type === Precondition::class);
        $controller = $route->handler instanceof Closure ? [] : [$route->handler[0]];

        return [...$controller, ...array_values(array_filter($types, $isService))];
    }

    private static function typeName(mixed $type): string
    {
        return $type instanceof ReflectionNamedType ? $type->getName() : '';
    }

    /**
     * @return Closure(Call): mixed
     *
     * @throws InvalidArgumentException when no request can give the parameter its value
     */
    private function argument(ReflectionParameter $parameter): Closure
    {
        $name = $parameter->getName();
        $type = self::typeName($parameter->getType());
        $segment = array_find(
            $this->segments,
            static fn(Segment $segment): bool => $segment->isParameter() && $segment->text === $name,
        );

        return $segment === null ? $this->typed($parameter, $type) : self::fromPath($segment, $type);
    }

    /**
     * @return Closure(Call): mixed
     */
    private static function fromPath(Segment $segment, string $type): Closure
    {
        $expected = $segment->kind === 'int' ? 'int' : 'string';

        return $type === $expected
            ? static fn(Call $call): int|string => $call->parameters[$segment->text]
            : throw new InvalidArgumentException(sprintf(
                'The path gives {%s} as %s, and the handler takes it as "%s".',
                ...[$segment->text, $expected, $type],
            ));
    }

    /**
     * @return Closure(Call): mixed
     */
    private function typed(ReflectionParameter $parameter, string $type): Closure
    {
        $read = [
            ServerRequestInterface::class => static fn(Call $call): object => $call->request,
            PageRequest::class => static fn(Call $call): object => $call->page(),
            Precondition::class => static fn(Call $call): object => new Precondition($call->request),
        ];

        return is_subclass_of($type, Params::class)
            ? static fn(Call $call): object => ($call->params)()
            : $read[$type] ?? $this->service($parameter, $type);
    }

    /**
     * What a middleware put in the request under its class, such as the `Session`, or a service of the container.
     *
     * @return Closure(Call): mixed
     */
    private function service(ReflectionParameter $parameter, string $type): Closure
    {
        return class_exists($type) || interface_exists($type)
            ? fn(Call $call): mixed => $call->request->getAttribute($type) ?? $this->container->get($type)
            : throw new InvalidArgumentException(sprintf(
                'The path has no {%1$s} for the parameter $%1$s of the handler.',
                $parameter->getName(),
            ));
    }

    /**
     * @throws InvalidArgumentException when a field of the params cannot be read from the request
     */
    private function checkParams(): void
    {
        $isQueryable = static fn(Field $field): bool => $field->isQueryable();

        if ($this->readsQuery() && !array_all($this->params->fields ?? [], $isQueryable)) {
            throw new InvalidArgumentException(
                'A query is text: an object or a file goes in the body of a POST, a PUT or a PATCH.',
            );
        }
    }

    /**
     * @throws InvalidArgumentException when the contract misses what the handler answers, shows a stored model, or has
     *     a field whose type JSON cannot show
     */
    private function checkAnswer(): void
    {
        if (in_array($this->answer, self::HOLDERS, true) && $this->route->returns === null) {
            throw new InvalidArgumentException('Say what it answers: ->returns(UserResponse::class).');
        }

        if (class_exists($this->answer) && new ReflectionClass($this->answer)->getAttributes(Model::class) !== []) {
            throw new InvalidArgumentException('It answers a model: answer its response, the public contract.');
        }

        ResponseSchema::of($this);
    }

    /**
     * Whether the params come from the query: a `DELETE` has no body that a server on the way would let through
     * (RFC 9110 §9.3.5).
     */
    public function readsQuery(): bool
    {
        return in_array($this->route->method, ['GET', 'DELETE'], true);
    }
}
