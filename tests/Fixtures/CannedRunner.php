<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use LogicException;
use Orbel\Console\ProcessRunner;
use Override;

/**
 * Answers every captured command with the same output, such as the settings that `phpstan dump-parameters` prints.
 */
final readonly class CannedRunner implements ProcessRunner
{
    public function __construct(private string $output) {}

    /**
     * The output of `phpstan dump-parameters --json` for these settings, with the note PHPStan writes first.
     *
     * @param array<string, mixed> $parameters
     */
    public static function phpstan(array $parameters): self
    {
        $json = json_encode($parameters, JSON_THROW_ON_ERROR);

        return new self("Note: Using configuration file /app/phpstan.neon.dist.\n" . $json);
    }

    #[Override]
    public function capture(array $command): array
    {
        return ['exit_code' => 0, 'output' => $this->output];
    }

    #[Override]
    public function stream(array $command): int
    {
        throw new LogicException('Only capture() is answered.');
    }
}
