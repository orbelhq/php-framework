<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Observability\Log;
use Orbel\Observability\Logging\Logger;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Throwable;

/** @internal */
final readonly class Commands
{
    /**
     * @param Closure(): Logger $logger
     * @param array<string, Closure(): Command> $commands by name: only the one that is asked is built
     */
    public function __construct(private Closure $logger, private array $commands) {}

    /**
     * @param list<string> $words
     * @return int the exit code: 0 done, 1 refused, 2 unknown word
     */
    public function run(array $words): int
    {
        try {
            Log::start(($this->logger)());

            return $this->start($words[0] ?? '', array_slice($words, 1));
        } catch (Throwable $error) {
            return self::refuse(self::explanation($error), 1);
        } finally {
            Log::stop();
        }
    }

    /** @param list<string> $words */
    private function start(string $name, array $words): int
    {
        if (!isset($this->commands[$name])) {
            $names = implode(', ', array_keys($this->commands));

            return self::refuse("The program does not know \"{$name}\". It accepts: {$names} (L3).", 2);
        }

        $this->commands[$name]()->run($words, self::say(...));

        return 0;
    }

    /** The sentence can quote what a person sent: only the person who starts the command reads it. */
    private static function explanation(Throwable $error): string
    {
        $isSaid = $error instanceof DatabaseError && $error->failure === Failure::ConnectionLost;

        return $error->getMessage() . ($isSaid ? '' : self::databaseSentence($error));
    }

    private static function databaseSentence(?Throwable $error): string
    {
        return match (true) {
            $error === null => '',
            $error instanceof SqlError => "\n{$error->sentence}",
            default => self::databaseSentence($error->getPrevious()),
        };
    }

    private static function say(string $sentence): void
    {
        file_put_contents('php://output', "{$sentence}\n");
    }

    private static function refuse(string $sentence, int $code): int
    {
        file_put_contents('php://stderr', "{$sentence}\n");

        return $code;
    }
}
