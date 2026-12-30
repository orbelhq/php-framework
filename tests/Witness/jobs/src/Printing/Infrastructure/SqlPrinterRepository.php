<?php

declare(strict_types=1);

namespace Printshop\Printing\Infrastructure;

use Orbel\Persistence\Database;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\Reads;
use Override;
use Printshop\Printing\Domain\Printer;
use Printshop\Printing\Domain\PrinterRepository;
use Printshop\Printing\Domain\PrinterState;

final readonly class SqlPrinterRepository implements PrinterRepository
{
    public function __construct(private Database $database, private Reads $reads) {}

    #[Override]
    public function getOnly(): Printer
    {
        try {
            return $this->database->get(Printer::class, 'FROM printers WHERE id = ?', Printer::only());
        } catch (NotFound) {
            return Printer::install();
        }
    }

    #[Override]
    public function currentState(): PrinterState
    {
        $rows = $this->reads->rows('SELECT state FROM printers WHERE id = ?', Printer::only());

        return $rows === [] ? PrinterState::Ready : PrinterState::from($rows[0]->text('state'));
    }

    #[Override]
    public function save(Printer $printer): void
    {
        $this->database->save('printers', $printer);
    }
}
