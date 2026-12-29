<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use Orbel\Observability\Log;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement;
use Orbel\Persistence\Transaction;
use Orbel\Routing\FeatureState;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class FeatureCommand
{
    private const string OPEN_FOR_GOOD = '30 days';

    private const string ALL = 'SELECT name, state, changed_at FROM features';

    private const string ADD = 'INSERT INTO features (name, state, changed_at) VALUES (?, ?, ?)';

    private const string CHANGE = 'UPDATE features SET state = ?, changed_at = ? WHERE name = ? AND state <> ?';

    /** @param list<string> $names the features that the routes name */
    public function __construct(
        private Transaction $transaction,
        private array $names,
        private ClockInterface $clock,
    ) {}

    /** @return list<string> a line for each feature */
    public function lines(): array
    {
        if ($this->names === []) {
            return ['No route has the word ->feature(…).'];
        }

        $all = Statement::of(self::ALL, []);
        $rows = $this->transaction->run(fn(): array => $this->transaction->rows($all));
        $changed = array_combine(array_map(static fn(Row $row): string => $row->text('name'), $rows), $rows);

        $line = fn(string $name): string => "{$name}: " . $this->state($name, $changed[$name] ?? null);

        return array_map($line, $this->names);
    }

    public function change(string $name, string $state): void
    {
        if (!in_array($name, $this->names, true)) {
            throw new InvalidArgumentException(
                "No route has the feature \"{$name}\". The features are: " . implode(', ', $this->names) . ' (E15).',
            );
        }

        if (FeatureState::read($state) === null) {
            throw new InvalidArgumentException(
                "\"{$state}\" is not a state. "
                . 'Write on for everybody, off for nobody, or a share from 1% to 99% (E15).',
            );
        }

        $this->transaction->run(fn() => $this->store($name, $state));
        Log::info('feature.changed', 'A feature changed', ['feature.name' => $name, 'feature.state' => $state]);
    }

    private function state(string $name, ?Row $row): string
    {
        if ($row === null) {
            return 'never changed';
        }

        [$state, $changedAt] = [$row->text('state'), $row->time('changed_at')];
        $isForGood = $state === 'on' && $changedAt <= $this->clock->now()->modify('-' . self::OPEN_FOR_GOOD);

        return "{$state} since {$changedAt->format('Y-m-d')}" . ($isForGood ? self::advice($name) : '');
    }

    private static function advice(string $name): string
    {
        return '. Everybody has it since ' . self::OPEN_FOR_GOOD
            . ": remove ->feature('{$name}') from its route (E19).";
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
