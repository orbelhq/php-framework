<?php

declare(strict_types=1);

namespace Orbel\Routing\Features;

use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;

/** @internal */
final class Features
{
    private const int NANOSECONDS_KEPT = 1_000_000_000;

    /** @var array<string, FeatureState> by feature */
    private array $openings = [];

    private ?int $readAt = null;

    /** @param FeatureState $untouched the state of a feature that nobody opened or closed */
    public function __construct(private readonly Source $source, private readonly FeatureState $untouched) {}

    public function isOpen(string $feature, string $clientIp): bool
    {
        return ($this->openings()[$feature] ?? $this->untouched)->isOpenFor($feature, $clientIp);
    }

    /** @return array<string, FeatureState> */
    private function openings(): array
    {
        if ($this->readAt === null || hrtime(true) - $this->readAt > self::NANOSECONDS_KEPT) {
            $this->openings = $this->read();
            $this->readAt = hrtime(true);
        }

        return $this->openings;
    }

    /** @return array<string, FeatureState> */
    private function read(): array
    {
        $openings = [];

        foreach ($this->source->rows(Statement::of('SELECT name, state FROM feature_flags', [])) as $row) {
            $openings[$row->text('name')] = FeatureState::read($row->text('state'));
        }

        return array_filter($openings);
    }
}
