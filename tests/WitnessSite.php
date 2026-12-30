<?php

declare(strict_types=1);

namespace Orbel\Tests;

use Closure;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Console\Command;
use Orbel\Discovery\ProjectFolder;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\App;
use Orbel\Observability\Steps;
use Orbel\Tests\Persistence\TestDatabase;
use RuntimeException;

/** A witness, with the core that a server starts. */
final readonly class WitnessSite
{
    private App $app;

    /** @var array<string, Closure(): Command> */
    private array $commands;

    /** @param array<string, string> $given the settings that this test chooses */
    public function __construct(string $witness, TestDatabase $database, array $given = [])
    {
        $settings = new CoreSettings([
            'DATABASE_URL' => $database->address,
            'SESSIONS_PER_USER' => '3',
            'REQUESTS_PER_MINUTE' => '1000000',
            'SIGN_INS_PER_IP' => '7000',
            'TRUSTED_PROXIES' => 'none',
            'ENCRYPTION_KEY' => base64_encode(str_repeat('a', 32)),
            ...$given,
        ]);
        $project = new ProjectFolder(__DIR__ . "/Witness/{$witness}");
        $this->commands = CompositionRoot::commands($settings, $project);
        $this->command('migrate');
        $this->app = new CompositionRoot($settings, $project)->app(Steps::ofAStart());
    }

    /** @return list<string> what it says */
    public function command(string $name, string ...$words): array
    {
        $said = [];
        $command = $this->commands[$name] ?? throw new RuntimeException("No command is named {$name}.");
        $command()->run(array_values($words), static function (string $sentence) use (&$said): void {
            $said[] = $sentence;
        });

        return $said;
    }

    /** @param array<string, string> $headers the names are in lower case */
    public function call(string $request, string $body = '', array $headers = []): OutgoingResponse
    {
        return $this->app->handle(new Request(
            (string) strstr($request, ' ', before_needle: true),
            ltrim((string) strstr($request, ' ')),
            ['content-type' => 'application/json', ...$headers],
            static fn(): string => $body,
            '203.0.113.7',
        ), Steps::ofARequest());
    }
}
