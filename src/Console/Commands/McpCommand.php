<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Codec\Json;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\OpenFile;
use Orbel\Foundation\Version;
use Orbel\Mcp\Server;
use Orbel\Mcp\Tools;
use Override;
use Throwable;

/**
 * The development MCP server: AI agents that write the project call its tools over stdio (JSON-RPC 2.0,
 * one message per line). Each tool runs an `orbel` command with `--json` and returns what it prints.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class McpCommand implements Command, Tools
{
    /** @var resource */
    private mixed $input;

    /**
     * @param list<Command> $tools the commands that it serves, by their name
     * @param resource|null $input
     */
    public function __construct(private array $tools, mixed $input = null)
    {
        $this->input = $input ?? STDIN;
    }

    #[Override]
    public function name(): string
    {
        return 'mcp';
    }

    #[Override]
    public function description(): string
    {
        return 'Start the development MCP server on stdio, for the AI agents that write the project';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $server = new Server(['name' => 'orbel', 'version' => Version::ofCore()], $this);

        while (($line = fgets($this->input)) !== false) {
            self::answer($server, $line, $output);
        }

        return 0;
    }

    #[Override]
    public function list(): array
    {
        $tools = [];

        foreach ($this->tools as $command) {
            $tools[] = [
                'name' => $command->name(),
                'description' => $command->description(),
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            ];
        }

        return $tools;
    }

    #[Override]
    public function call(string $name, array $arguments): ?array
    {
        $command = array_find($this->tools, static fn(Command $tool): bool => $tool->name() === $name);

        return $command === null ? null : self::runTool($command);
    }

    /**
     * Prints the answer to one message, if it is not a notification.
     */
    private static function answer(Server $server, string $line, Output $output): void
    {
        $answer = $server->answer($line);

        if ($answer !== null) {
            $output->json($answer->message);
        }
    }

    /**
     * Runs the command with `--json`: its output is the text of the result, its failure an error.
     *
     * @return array{content: list<array{type: string, text: string}>, isError: bool}
     */
    private static function runTool(Command $command): array
    {
        $stream = Files::attempt(static fn() => fopen('php://memory', 'w+b'), 'open a stream in memory');

        try {
            $exitCode = $command->run(Arguments::parse(['--json']), new Output($stream));
        } catch (Throwable $error) {
            return Server::text(Json::encode(['error' => $error->getMessage()]), true);
        }

        return Server::text(trim(new OpenFile($stream)->contents()), $exitCode !== 0);
    }
}
