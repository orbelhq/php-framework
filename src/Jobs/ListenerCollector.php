<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Closure;
use LogicException;

/** @internal */
final class ListenerCollector
{
    /** `Listen::to(…)` is a whole instruction, so a listener finds here the file that is open. */
    private static ?self $open = null;

    /** @var list<Listen> */
    private array $listeners = [];

    private function __construct(public readonly string $domain) {}

    /**
     * @param Closure(): mixed $file
     * @param string $domain the folder of `src/` that holds the file
     * @return non-empty-list<Listen>
     */
    public static function in(Closure $file, string $name, string $domain): array
    {
        $reading = new self($domain);
        self::$open = $reading;

        try {
            $file();
        } finally {
            self::$open = null;
        }

        return $reading->listeners !== [] ? $reading->listeners : throw new LogicException(
            "{$name} declares no listener. Write one, such as "
            . "Listen::to('OrderPlaced', WriteReceipt::class), or delete the file (F1).",
        );
    }

    public static function opened(string $action): self
    {
        return self::$open ?? throw new LogicException(
            "{$action}: a listener is declared in src/<Domain>/EntryPoints/<Name>Listeners.php, "
            . 'that the core reads at the start (F1).',
        );
    }

    public function add(Listen $listener): void
    {
        $this->listeners[] = $listener;
    }
}
