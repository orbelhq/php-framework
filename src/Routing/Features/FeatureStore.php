<?php

declare(strict_types=1);

namespace Orbel\Routing\Features;

use InvalidArgumentException;
use Orbel\Observability\Log;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class FeatureStore
{
    private const int MAX_LENGTH = 100;

    private const string ALL = 'SELECT name, state, changed_at FROM feature_flags';

    private const string ADD = 'INSERT INTO feature_flags (name, state, changed_at) VALUES (?, ?, ?)';

    private const string CHANGE = 'UPDATE feature_flags SET state = ?, changed_at = ? WHERE name = ? AND state <> ?';

    public function __construct(
        private Transaction $transaction,
        private ClockInterface $clock,
        private FeatureGuards $guards,
    ) {}

    /** @return array<string, FeatureChange> the last change of each feature, by name */
    public function changes(): array
    {
        $all = Statement::of(self::ALL, []);
        $changes = [];

        foreach ($this->transaction->run(fn(): array => $this->transaction->rows($all)) as $row) {
            $changes[$row->text('name')] = new FeatureChange($row->text('state'), $row->time('changed_at'));
        }

        return $changes;
    }

    public function change(string $name, string $state): void
    {
        if (strlen($state) > self::MAX_LENGTH || FeatureState::read($state, $this->guards) === null) {
            throw new InvalidArgumentException(
                "\"{$state}\" is not a state. "
                . 'Write on for everybody, off for nobody, a share from 1% to 99%, '
                . 'or the name of one guard of the project, of 100 characters at most (E15).',
            );
        }

        $this->transaction->run(fn() => $this->store($name, $state));
        Log::info('feature.changed', 'A feature changed', ['feature.name' => $name, 'feature.state' => $state]);
    }

    private function store(string $name, string $state): void
    {
        $now = $this->clock->now();
        $isNew = $this->transaction->insertOrIgnore(self::ADD, $name, $state, $now);

        if (!$isNew) {
            $this->transaction->execute(self::CHANGE, $state, $now, $name, $state);
        }
    }
}
