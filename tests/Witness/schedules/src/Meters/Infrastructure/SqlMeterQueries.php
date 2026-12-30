<?php

declare(strict_types=1);

namespace Energy\Meters\Infrastructure;

use Energy\Meters\Application\MeterQueries;
use Energy\Meters\Domain\Meter;
use Energy\Meters\Domain\MeterState;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlMeterQueries implements MeterQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function mainState(Caller $caller): MeterState
    {
        $rows = $this->reads->rows('SELECT state FROM meters WHERE id = ?', Meter::main());

        return $rows === [] ? MeterState::Ready : MeterState::from($rows[0]->text('state'));
    }
}
