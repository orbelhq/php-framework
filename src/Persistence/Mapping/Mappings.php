<?php

declare(strict_types=1);

namespace Orbel\Persistence\Mapping;

use LogicException;
use Orbel\Domain\UnknownClass;
use ReflectionClass;

/** @internal */
final readonly class Mappings
{
    /** @var array<class-string, Mapping> */
    private array $known;

    /** @var array<class-string, string> why a class cannot be stored or shown: many never need to be */
    private array $refusals;

    /** @param list<class-string> $classes all the classes that an action can store or read */
    public function __construct(array $classes)
    {
        [$known, $refusals] = [[], []];

        foreach ($classes as $class) {
            try {
                $known[$class] = MappingReader::read(new ReflectionClass($class));
            } catch (LogicException $refusal) {
                $refusals[$class] = $refusal->getMessage();
            }
        }

        [$this->known, $this->refusals] = [$known, $refusals];
    }

    /** @param class-string $class */
    public function of(string $class): Mapping
    {
        if (isset($this->refusals[$class])) {
            throw new LogicException($this->refusals[$class]);
        }

        return $this->known[$class] ?? throw UnknownClass::named($class);
    }
}
