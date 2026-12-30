<?php

declare(strict_types=1);

namespace Energy\Meters\Infrastructure;

use Energy\Meters\Domain\Meter;
use Energy\Meters\Domain\MeterRepository;
use Orbel\Persistence\Database;
use Orbel\Persistence\NotFound;
use Override;

final readonly class SqlMeterRepository implements MeterRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function getMain(): Meter
    {
        try {
            return $this->database->get(Meter::class, 'FROM meters WHERE id = ?', Meter::main());
        } catch (NotFound) {
            return Meter::install();
        }
    }

    #[Override]
    public function save(Meter $meter): void
    {
        $this->database->save('meters', $meter);
    }
}
