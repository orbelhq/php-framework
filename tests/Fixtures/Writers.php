<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * Processes that write in the same file of SQLite, as the workers of the API do.
 */
final readonly class Writers
{
    /**
     * @param list<string> $options those of PHP
     */
    public function __construct(private string $folder, private array $options = []) {}

    /**
     * Writes again and again in each process for this time, in the ways of a project, once all of them are ready.
     *
     * @param positive-int $count
     *
     * @return non-empty-list<int> how many writes each process made, in ascending order
     */
    public function shares(int $count, float $seconds): array
    {
        $code = <<<'PHP'
            $ways = [
                fn() => $database->run('INSERT INTO notes (writer) VALUES (?)', ['run']),
                fn() => $database->select('INSERT INTO notes (writer) VALUES (?) RETURNING id', ['select']),
                fn() => $database->transaction(fn() => $database->run('DELETE FROM notes WHERE id = 1')),
            ];
            echo "ready\n";
            $start = (float) fgets(STDIN);
            time_sleep_until($start);
            for ($turn = 0; microtime(true) < $start + (float) $argv[3]; ++$turn) {
                $ways[$turn % 3]();
            }
            echo $turn;
            PHP;
        $writers = $this->startTogether($count, $code, [(string) $seconds]);
        $shares = array_map(static fn(WriterProcess $writer): int => (int) $writer->rest(), $writers);
        sort($shares);

        return $shares;
    }

    /**
     * Starts processes that say when they are ready, then wait for the time to start at: a late one would write less.
     *
     * @param positive-int $count
     * @param list<string> $arguments from `$argv[3]` on
     *
     * @return non-empty-list<WriterProcess>
     */
    private function startTogether(int $count, string $code, array $arguments): array
    {
        $writers = array_map(fn(): WriterProcess => $this->start($code, $arguments), range(1, $count));
        array_walk($writers, static fn(WriterProcess $writer): string => $writer->line());
        $start = (string) (microtime(true) + 0.3);
        array_walk($writers, static fn(WriterProcess $writer) => $writer->tell($start));

        return $writers;
    }

    /**
     * Starts a process that runs the code with `$database` open.
     *
     * @param list<string> $arguments from `$argv[3]` on
     */
    public function start(string $code, array $arguments = []): WriterProcess
    {
        $open = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $database = Orbel\Database\Database::open('sqlite:' . $argv[2] . '/database.sqlite', '');
            PHP;

        return new WriterProcess(
            [PHP_BINARY, ...$this->options, '-r', $open . $code, dirname(__DIR__, 2), $this->folder, ...$arguments],
        );
    }
}
