<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Orbel\Jobs\Execution\JobAction;

/**
 * The kinds of jobs work one after the other, so a long queue does not keep the others waiting (F18).
 *
 * @internal
 */
final class Turns
{
    /** @var list<JobAction> the ones that had their turn */
    private array $served = [];

    /**
     * @param list<JobAction> $ready
     * @return list<JobAction> the ones that wait for their turn first
     */
    public function order(array $ready): array
    {
        $waiting = array_filter($ready, fn(JobAction $action): bool => !in_array($action, $this->served, true));

        if ($waiting === []) {
            $this->served = [];
        }

        return array_values($waiting + $ready);
    }

    public function serve(JobAction $action): void
    {
        if (!in_array($action, $this->served, true)) {
            $this->served[] = $action;
        }
    }
}
