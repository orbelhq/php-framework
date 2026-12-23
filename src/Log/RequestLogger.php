<?php

declare(strict_types=1);

namespace Orbel\Log;

use Closure;
use Override;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

/**
 * Gives the lines that follow the ids of the request being handled, whatever the logger that writes them: the one of
 * Orbel, or that of the project.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class RequestLogger extends AbstractLogger
{
    /** @var array<string, string> the `request_id` of the current request, and its `trace_id` */
    private array $ids = [];

    private function __construct(private readonly LoggerInterface $logger) {}

    public static function around(LoggerInterface $logger): self
    {
        return $logger instanceof self ? $logger : new self($logger);
    }

    /**
     * Runs the work, whose lines carry these ids.
     *
     * @template T
     *
     * @param array<string, string> $ids
     * @param Closure(): T $work
     *
     * @return T
     */
    public function during(array $ids, Closure $work): mixed
    {
        [$before, $this->ids] = [$this->ids, $ids];

        try {
            return $work();
        } finally {
            $this->ids = $before;
        }
    }

    /**
     * @param array<mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $context = array_diff_key($context, $this->ids) + $this->ids;

        $this->logger->log($level, $this->unplaced((string) $message), $context);
    }

    /**
     * No placeholder takes an id: a text of a client, `{request_id} {"request_id":"forged"}`, would move it from the
     * end of the line, where it is looked for.
     */
    private function unplaced(string $message): string
    {
        $names = array_keys($this->ids);
        $placeholder = static fn(string $name): string => '{' . $name . '}';
        $plain = static fn(string $name): string => '{ ' . $name . ' }';

        return str_replace(array_map($placeholder, $names), array_map($plain, $names), $message);
    }
}
