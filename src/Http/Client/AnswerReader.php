<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Orbel\Validation\Fault;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\ObjectReader;
use Orbel\Validation\Reader\TypeReader;
use SensitiveParameter;

/**
 * Makes objects of a project from the JSON of a service, once each field is checked (B43).
 *
 * @internal
 * @template T of object
 */
final readonly class AnswerReader
{
    private ObjectReader $fields;

    private Faults $faults;

    /** @param class-string<T> $type */
    public function __construct(private HttpResponse $response, private string $type)
    {
        $this->fields = TypeReader::ofAService()->object($type);
        $this->faults = new Faults();
    }

    /** @return T */
    public function one(#[SensitiveParameter] mixed $json): object
    {
        return $this->object($json, new FieldPath($this->faults)) ?? throw $this->failure();
    }

    /** @return list<T> */
    public function all(#[SensitiveParameter] mixed $json): array
    {
        if (!is_array($json)) {
            throw new ServiceFailed('The answer of the service is not a list.', $this->response);
        }

        $path = new FieldPath($this->faults);
        $objects = [];

        foreach (array_values($json) as $position => $one) {
            $objects[] = $this->object($one, $path->in($position));
        }

        return $path->isRefused() ? throw $this->failure() : array_values(array_filter($objects));
    }

    /** @return ?T */
    private function object(#[SensitiveParameter] mixed $json, FieldPath $path): ?object
    {
        $read = $this->fields->read($json, $path);

        return $read instanceof $this->type ? $read : null;
    }

    /** Without the messages of the values, that can repeat what the service says about a person. */
    private function failure(): ServiceFailed
    {
        $wrong = array_map(
            static fn(Fault $fault): string => ltrim("{$fault->field} {$fault->code}"),
            $this->faults->all,
        );

        return new ServiceFailed("The answer is not a {$this->type}: " . implode(', ', $wrong) . '.', $this->response);
    }
}
