<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use InvalidArgumentException;
use Orbel\Http\HttpException;
use Orbel\Http\Problem;
use Throwable;

/**
 * The problems that a project gives to the errors of its domains, which import nothing of Orbel.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Problems
{
    /** @var array<string, Problem> by the class of the error */
    private array $problems = [];

    /**
     * @param array<string, int|Problem> $problems
     *
     * @throws InvalidArgumentException when a class is not an error or has a problem already, or a status is no refusal
     */
    public function add(array $problems): void
    {
        foreach ($problems as $class => $problem) {
            if (!is_a($class, Throwable::class, true)) {
                throw new InvalidArgumentException(sprintf('%s is not a class of errors.', $class));
            }

            if (isset($this->problems[$class])) {
                throw new InvalidArgumentException(sprintf('%s has two problems: give it one.', $class));
            }

            $this->problems[$class] = is_int($problem) ? new Problem($problem) : $problem;
        }
    }

    /**
     * The refusal that the client reads, of the class of the error or of the nearest parent that has one; the error
     * itself without one.
     */
    public function of(Throwable $error): Throwable
    {
        $classes = [$error::class, ...array_values(class_parents($error)), ...array_values(class_implements($error))];
        $class = array_find($classes, fn(string $class): bool => isset($this->problems[$class]));

        if ($class === null) {
            return $error;
        }

        $problem = $this->problems[$class];

        return new HttpException($problem->status, $error->getMessage())
            ->extensions($problem->members())
            ->causedBy($error);
    }
}
