<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use Closure;
use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Application\ActionSignature;
use Orbel\Application\Caller;
use Orbel\Domain\Identifier;

/**
 * The query that lists the items of a schedule.
 *
 * @internal
 */
final readonly class ItemQuery
{
    /** @param string $field the one of the action that receives an identifier */
    private function __construct(public string $field, private ActionMethod $query) {}

    /**
     * @param class-string $queries
     * @param class-string $action
     */
    public static function of(string $queries, string $method, string $action): self
    {
        $query = ActionMethod::of($queries, $method);
        $identifier = $query->listed();
        $signature = ActionSignature::withoutAddress($query);
        $needsMore = $signature->address !== [] || $signature->hasInput();

        if ($identifier === null || !is_subclass_of($identifier, Identifier::class) || $needsMore) {
            throw new LogicException(
                "{$query->name()} takes the caller, and says which identifiers it lists, "
                . 'such as #[ListOf(ReceiptId::class)] (F33).',
            );
        }

        $run = ActionMethod::of($action, 'run');
        $field = ActionSignature::withoutAddress($run)->nameOf($identifier) ?? throw new LogicException(
            "{$run->name()} does not take the {$identifier} that {$query->name()} lists (F33).",
        );

        return new self($field, $query);
    }

    /**
     * @param Closure(class-string): object $build gives the queries
     * @return Closure(Caller): list<string>
     */
    public function reader(Closure $build): Closure
    {
        $list = $this->query->on($build($this->query->action));

        return fn(Caller $caller): array => $this->values($list($caller));
    }

    /** @return list<string> */
    private function values(mixed $items): array
    {
        $values = [];

        foreach (is_array($items) ? $items : [null] as $item) {
            $values[] = $item instanceof Identifier ? $item->value : throw new LogicException(
                "{$this->query->name()} gives something that is not an identifier (F33).",
            );
        }

        return $values;
    }
}
