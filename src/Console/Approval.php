<?php

declare(strict_types=1);

namespace Orbel\Console;

use LogicException;

/**
 * What `orbel approve` checked, and wrote in `approved.json`. A server only prepares the tables of that code (G10).
 *
 * @internal
 */
final readonly class Approval
{
    private const string FILE = 'approved.json';

    private const string ADVICE = 'Run `orbel approve`, save approved.json with the code, then publish both (G10).';

    public function __construct(private string $root) {}

    public function refuseUnapproved(): void
    {
        $approved = $this->read();
        $now = new Fingerprint($this->root);
        self::refuseWhen(($approved['code'] ?? '') !== $now->code(), 'This code is not the one that was approved.');
        $migrations = (array) ($approved['migrations'] ?? []);

        foreach ($now->migrations() as $file => $hash) {
            self::refuseWhen(($migrations[$file] ?? '') !== $hash, "{$file} is not a migration that was approved.");
        }
    }

    /** @return array<mixed> */
    private function read(): array
    {
        $path = "{$this->root}/" . self::FILE;
        self::refuseWhen(!is_file($path), 'Nobody approved this code: approved.json does not exist.');
        $approved = json_decode((string) file_get_contents($path), associative: true);

        return is_array($approved) ? $approved : self::refuse('approved.json is not what `orbel approve` writes.');
    }

    private static function refuseWhen(bool $isWrong, string $reason): void
    {
        if ($isWrong) {
            self::refuse($reason);
        }
    }

    private static function refuse(string $reason): never
    {
        throw new LogicException("{$reason} " . self::ADVICE);
    }
}
