<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

use Orbel\Domain\AggregateRoot;
use Orbel\Domain\Error\Conflict;

/** @internal */
final class UniqueKey
{
    /**
     * The key `book_already_lent` of `Loans\Domain\Loan` is the refusal `Loans\Domain\Errors\BookAlreadyLent`.
     *
     * @param class-string<AggregateRoot> $aggregate
     */
    public static function refusal(string $aggregate, string $key): ?Conflict
    {
        $domain = substr($aggregate, 0, (int) strrpos($aggregate, '\\'));
        $class = "{$domain}\\Errors\\" . str_replace('_', '', ucwords($key, '_'));

        return is_subclass_of($class, Conflict::class) ? new $class() : null;
    }
}
