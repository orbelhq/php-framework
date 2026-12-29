<?php

declare(strict_types=1);

namespace Orbel\Observability;

use Closure;
use DateTimeImmutable;
use DateTimeZone;

/** @internal */
final class Journal
{
    /** @var array<string, mixed> */
    private array $context = [];

    public function __construct(
        private readonly Output $output,
        private readonly Program $program = new Program(),
        private readonly Level $lowest = Level::Info,
        public readonly HiddenFields $hidden = new HiddenFields(),
    ) {}

    public function write(Fact $fact): void
    {
        if (!$fact->level->reaches($this->lowest)) {
            return;
        }

        $time = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $fields = $fact->fields([...$this->program->fields(), ...$this->context]);

        $this->output->write(Line::of(['timestamp' => $time->format('Y-m-d\TH:i:s.v\Z'), ...$fields]));
    }

    /**
     * @template T
     * @param array<string, mixed> $fields
     * @param Closure(): T $work
     * @return T
     */
    public function during(array $fields, Closure $work): mixed
    {
        $before = $this->context;
        $this->context = [...$before, ...$fields];

        try {
            return $work();
        } finally {
            $this->context = $before;
        }
    }

    public function close(): void
    {
        $this->output->close();
    }
}
