<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Orbel\Routing\Features\FeatureChange;
use Orbel\Routing\Features\FeatureStore;
use Override;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class FeatureCommand implements Command
{
    private const string OPEN_FOR_GOOD = '30 days';

    /** @param list<string> $names the features that the routes name */
    public function __construct(private FeatureStore $store, private array $names, private ClockInterface $clock) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        [$name, $state] = [$words[0] ?? '', $words[1] ?? ''];

        if ($name !== '') {
            $this->refuseUnknown($name);
            $this->store->change($name, $state);
        }

        if ($this->names === []) {
            $say('No route has the word ->feature(…).');

            return;
        }

        $changes = $this->store->changes();

        foreach ($this->names as $name) {
            $say("{$name}: " . $this->state($name, $changes[$name] ?? null));
        }
    }

    private function state(string $name, ?FeatureChange $change): string
    {
        if ($change === null) {
            return 'never changed';
        }

        $since = "{$change->state} since {$change->changedAt->format('Y-m-d')}";

        return $this->isOpenForGood($change) ? "{$since}. " . self::advice($name) : $since;
    }

    private function isOpenForGood(FeatureChange $change): bool
    {
        $limit = $this->clock->now()->modify('-' . self::OPEN_FOR_GOOD);

        return $change->state === 'on' && $change->changedAt <= $limit;
    }

    private static function advice(string $name): string
    {
        return 'Everybody has it since ' . self::OPEN_FOR_GOOD
            . ": remove ->feature('{$name}') from its route (E19).";
    }

    private function refuseUnknown(string $name): void
    {
        if (!in_array($name, $this->names, true)) {
            throw new InvalidArgumentException(
                "No route has the feature \"{$name}\". The features are: " . implode(', ', $this->names) . ' (E15).',
            );
        }
    }
}
