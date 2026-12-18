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
            $cells = array_map(static fn(string $cell, int $index): string => str_pad($cell, $widths[$index]), $row, array_keys($row));
            $this->line(rtrim(implode('  ', $cells)));
        }
    }
}
