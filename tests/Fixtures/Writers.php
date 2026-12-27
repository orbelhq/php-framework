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
     * Writes again and again in each process for this time, in the ways of a project.
     *
     * @param positive-int $count
     *
     * @return non-empty-list<int> how many writes each process made, in ascending order
     */
    public function shares(int $count, float $seconds): array
    {
        $code = <<<'PHP'
            $start = (float) $argv[3];
            $ways = [
                fn() => $database->run('INSERT INTO notes (writer) VALUES (?)', ['run']),
                fn() => $database->select('INSERT INTO notes (writer) VALUES (?) RETURNING id', ['select']),
                fn() => $database->transaction(fn() => $database->run('DELETE FROM notes WHERE id = 1')),
            ];
            time_sleep_until($start);
            for ($turn = 0; microtime(true) < $start + (float) $argv[4]; ++$turn) {
                $ways[$turn % 3]();
            }
            echo $turn;
            PHP;
        $arguments = [(string) (microtime(true) + 0.3), (string) $seconds];
        $writers = array_map(fn(): WriterProcess => $this->start($code, $arguments), range(1, $count));

        $shares = array_map(static fn(WriterProcess $writer): int => (int) $writer->rest(), $writers);
        sort($shares);

        return $shares;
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
