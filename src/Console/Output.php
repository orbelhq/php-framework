<?php

declare(strict_types=1);

namespace Orbel\Console;

use JsonException;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\OpenFile;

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

    /**
     * @throws JsonException when the value holds text that is no UTF-8
     */
    public function json(mixed $value): void
    {
        $this->line(TerminalJson::encode($value));
    }

    /**
     * Prints the result of a command: the value with `--json`, the text otherwise.
     */
    public function result(Arguments $arguments, mixed $value, string $text): void
    {
        if ($arguments->json()) {
            $this->json($value);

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
        $widths = array_reduce($rows, self::wider(...), []);

        foreach ($rows as $row) {
            $cells = array_map(
                static fn(string $cell, int $index): string => mb_str_pad($cell, $widths[$index]),
                $row,
                array_keys($row),
            );
            $this->line(rtrim(implode('  ', $cells)));
        }
    }

    /**
     * The width of each column, widened to the cells of the row.
     *
     * @param array<int, int> $widths
     * @param list<string> $row
     *
     * @return array<int, int>
     */
    private static function wider(array $widths, array $row): array
    {
        foreach ($row as $index => $cell) {
            $widths[$index] = max($widths[$index] ?? 0, mb_strlen($cell));
        }

        return $widths;
    }
}
