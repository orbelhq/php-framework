<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\OpenFile;
use Orbel\Http\Json;

/**
 * Writes text or JSON to a stream (stdout by default).
 */
final class Output
{
    private OpenFile $stream;

    /**
     * @param resource|null $stream
     */
    public function __construct($stream = null)
    {
        $this->stream = new OpenFile($stream ?? STDOUT);
    }

    /**
     * @throws FilesystemException when the line cannot be written
     */
    public function line(string $text = ''): void
    {
        $this->stream->write($text . PHP_EOL);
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
        if ($arguments->json()) {
            $this->json($data);

            return;
        }

        $this->line($text);
    }

    /**
     * Prints the files a command wrote and what to do next: `Created: routes/v2.php`, then the next step.
     *
     * @param list<string> $files
     */
    public function files(Arguments $arguments, string $verb, array $files, string $next): void
    {
        $text = sprintf('%s: %s%s%s', $verb, implode(', ', $files), PHP_EOL, $next);
        $this->result($arguments, ['files' => $files, 'next' => $next], $text);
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
