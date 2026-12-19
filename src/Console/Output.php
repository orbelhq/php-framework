<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Http\Json;

/**
 * Writes text or JSON to a stream (stdout by default).
 */
final class Output
{
    /** @var resource */
    private $stream;

    /**
     * @param resource|null $stream
     */
    public function __construct($stream = null)
    {
        $this->stream = $stream ?? STDOUT;
    }

    public function line(string $text = ''): void
    {
        fwrite($this->stream, $text . PHP_EOL);
    }

    public function json(mixed $data): void
    {
        $this->line(Json::encode($data));
    }

    /**
     * Prints the result of a command: the data with `--json`, the text otherwise.
     */
    public function result(Arguments $arguments, mixed $data, string $text): void
    {
        $arguments->json() ? $this->json($data) : $this->line($text);
    }

    /**
     * @param list<list<string>> $rows
     */
    public function table(array $rows): void
    {
        $widths = [];

        foreach ($rows as $row) {
            foreach ($row as $index => $cell) {
                $widths[$index] = max($widths[$index] ?? 0, mb_strlen($cell));
            }
        }

        foreach ($rows as $row) {
            $pad = static fn(string $cell, int $index): string => str_pad($cell, $widths[$index]);
            $cells = array_map($pad, $row, array_keys($row));
            $this->line(rtrim(implode('  ', $cells)));
        }
    }
}
