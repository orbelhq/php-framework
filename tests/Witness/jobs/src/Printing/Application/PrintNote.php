<?php

declare(strict_types=1);

namespace Printshop\Printing\Application;

use Orbel\Application\Caller;
use Orbel\Observability\Log;
use Printshop\Printing\Domain\Errors\PrinterLocked;
use Printshop\Printing\Domain\PageId;
use Printshop\Printing\Domain\PrintedText;
use Printshop\Printing\Domain\PrintedTextId;
use Printshop\Printing\Domain\PrintedTextRepository;
use Printshop\Printing\Domain\PrinterRepository;
use Printshop\Printing\Domain\PrinterState;
use RuntimeException;

final readonly class PrintNote
{
    public function __construct(private PrintedTextRepository $printedTexts, private PrinterRepository $printers) {}

    public function run(Caller $caller, PageId $orderId, string $text): void
    {
        $state = $this->printers->currentState();

        match ($text) {
            'fragile' => self::refuseUnlessReady($state),
            'slow' => self::work(4),
            'endless' => self::work($state === PrinterState::Ready ? 0 : 600),
            'deadly' => self::breakDown(),
            'missing' => $this->printedTexts->get(PrintedTextId::new()),
            default => null,
        };

        $place = $this->printedTexts->nextPlace($orderId);
        $this->printedTexts->save(PrintedText::print(PrintedTextId::new(), $orderId, $place, $text, $caller->id));
    }

    private static function refuseUnlessReady(PrinterState $state): void
    {
        PrinterLocked::when($state === PrinterState::Locked);

        if ($state === PrinterState::Jammed) {
            throw new RuntimeException('The printer is jammed.');
        }
    }

    private static function work(int $seconds): void
    {
        Log::info('printer.busy', 'The printer starts a long work');

        // A signal ends a pause.
        while ($seconds > 0) {
            $seconds = sleep($seconds);
        }
    }

    private static function breakDown(): never
    {
        Log::error('printer.broken', 'The printer is broken');
        posix_kill(posix_getpid(), SIGKILL);
        exit;
    }
}
