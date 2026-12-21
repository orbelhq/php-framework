<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Bypasses;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ProcessRunner;
use Override;

/**
 * The single verification: no check turned off, code style, static analysis and tests. A task is done when it
 * passes; the git hooks and the CI run it too.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class CheckCommand implements Command
{
    private const array STEPS = [
        'style' => [PHP_BINARY, 'vendor/bin/php-cs-fixer', 'check', '--diff', '--show-progress=none'],
        'analyse' => [PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G'],
        'tests' => [PHP_BINARY, 'vendor/bin/phpunit', '--no-progress'],
    ];

    public function __construct(private ProcessRunner $runner, private Bypasses $bypasses) {}

    #[Override]
    public function name(): string
    {
        return 'check';
    }

    #[Override]
    public function description(): string
    {
        return 'Run bypass detection, code style, static analysis and tests; the work is done when this passes';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $steps = [$this->bypassStep()];

        foreach (self::STEPS as $name => $command) {
            $result = $this->runner->capture($command);
            $steps[] = ['name' => $name, 'passed' => $result['exit_code'] === 0] + $result;
        }

        $passed = array_all($steps, static fn(array $step): bool => $step['passed']);

        if ($arguments->json()) {
            $output->json(['passed' => $passed, 'steps' => $steps]);
        } else {
            $this->report($steps, $output);
        }

        return $passed ? 0 : 1;
    }

    /**
     * @return array{name: string, passed: bool, exit_code: int, output: string}
     */
    private function bypassStep(): array
    {
        $bypasses = $this->bypasses->find();
        $passed = $bypasses === [];

        return [
            'name' => 'bypasses',
            'passed' => $passed,
            'exit_code' => $passed ? 0 : 1,
            'output' => implode("\n", $bypasses),
        ];
    }

    /**
     * @param list<array{name: string, passed: bool, exit_code: int, output: string}> $steps
     */
    private function report(array $steps, Output $output): void
    {
        foreach ($steps as $step) {
            $output->line(sprintf('%s %s', $step['passed'] ? '✓' : '✗', $step['name']));

            if (!$step['passed']) {
                $output->line($step['output']);
            }
        }
    }
}
