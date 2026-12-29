<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use LogicException;
use Orbel\Application\PageRequest;
use Orbel\Http\Message\Body;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\QueryString;
use Orbel\Http\Message\Request;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\ActionSignature;
use Orbel\Routing\Route;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\ObjectReader;
use Orbel\Validation\TypeReader;
use Orbel\Validation\ValueReader;
use stdClass;

/** @internal */
final readonly class ArgumentResolver
{
    /**
     * @param array<string, ValueReader> $address by name, in the order of the address
     */
    private function __construct(
        private Route $route,
        private array $address,
        private ObjectReader $input,
        private bool $hasInput,
    ) {}

    public static function of(Route $route, ActionMethod $call): self
    {
        $signature = ActionSignature::of($call, $route->path);

        foreach ($route->headers as $field => $name) {
            if (!property_exists($signature->input, $field)) {
                throw new LogicException(
                    "{$route->path}: ->header('{$name}', '{$field}') names a field "
                    . "that {$call->name()} does not receive in its input (E6).",
                );
            }
        }

        $texts = new TypeReader(true, $route->maxItems, $route->headers);
        $types = self::readsQuery($route) ? $texts : new TypeReader(false, $route->maxItems, $route->headers);

        return new self(
            $route,
            array_map($texts->value(...), $signature->address),
            $signature->input === PageRequest::class ? $types->pageRequest() : $types->object($signature->input),
            $signature->hasInput(),
        );
    }

    /**
     * @param list<string> $values the ones of the address
     * @return list<mixed> the arguments that follow the caller
     */
    public function read(Request $request, array $values): array
    {
        $faults = new Faults();
        $path = new FieldPath($faults);
        $arguments = [];

        foreach (array_keys($this->address) as $position => $name) {
            $arguments[] = $this->address[$name]->read($values[$position] ?? null, $path->in($name));
        }

        $query = QueryString::read($request->query);
        $body = Body::read($request, $this->route->maxBytes);
        [$sent, $misplaced] = self::readsQuery($this->route) ? [$query, $body] : [$body, $query];
        $this->refuseMisplaced($sent, $misplaced, $path);
        $input = $this->input->read($this->withHeaders($sent, $request), $path);

        if ($faults->all !== []) {
            throw Problem::invalid($faults->all);
        }

        return $this->hasInput ? [...$arguments, $input] : $arguments;
    }

    private function refuseMisplaced(stdClass $sent, stdClass $misplaced, FieldPath $path): void
    {
        $headers = array_intersect(array_keys(get_object_vars($sent)), $this->route->headers);

        foreach ([...array_keys(get_object_vars($misplaced)), ...$headers] as $name) {
            $path->in($name)->refuse('unknown_field', 'is not known here');
        }
    }

    private function withHeaders(stdClass $sent, Request $request): stdClass
    {
        $fields = array_diff_key(get_object_vars($sent), array_flip($this->route->headers));

        foreach ($this->route->headers as $name) {
            $value = $request->header($name);
            $fields += $value === '' ? [] : [$name => $value];
        }

        return (object) $fields;
    }

    private static function readsQuery(Route $route): bool
    {
        return in_array($route->method, ['GET', 'DELETE'], true);
    }
}
