<?php

declare(strict_types=1);

namespace Orbel\Observability\Logging;

/** @internal */
final readonly class LogRecord
{
    /** @param array<string, mixed> $fields */
    public function __construct(
        public Level $level,
        private string $event,
        private string $message,
        private array $fields,
    ) {}

    /** @param array<string, mixed> $fields */
    public static function failure(array $fields): self
    {
        return new self(Level::Error, 'exception', 'Something failed', $fields);
    }

    /**
     * Its own names come first, so that no field can replace them.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function fields(array $context): array
    {
        return [
            'level' => $this->level->value,
            'message' => $this->message,
            'event.name' => $this->event,
            ...$context,
        ] + $this->fields;
    }
}
