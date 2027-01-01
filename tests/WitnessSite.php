<?php

declare(strict_types=1);

namespace Orbel\Tests;

use Closure;
use Orbel\Clock\SystemClock;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Substitutes;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Console\Command;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\App;
use Orbel\Observability\Metrics\Steps;
use Orbel\Testing\MemoryFileStore;
use Orbel\Tests\Persistence\TestDatabase;
use RuntimeException;

/** A witness, with the core that a server starts. */
final readonly class WitnessSite
{
    public MemoryFileStore $fileStore;

    private App $app;

    /** @var array<string, Closure(): Command> */
    private array $commands;

    /** @param array<string, string> $given the settings that this test chooses */
    public function __construct(string $witness, TestDatabase $database, array $given = [])
    {
        $chosen = [
            'DATABASE_URL' => $database->address,
            'SESSIONS_PER_USER' => '3',
            'REQUESTS_PER_MINUTE' => '1000000',
            'SIGN_INS_PER_IP' => '7000',
            'TRUSTED_PROXIES' => 'none',
            'ENCRYPTION_KEY' => base64_encode(str_repeat('a', 32)),
            ...$given,
        ];
        $settings = new CoreSettings($chosen);
        $project = new ProjectFolder(rtrim(__DIR__ . "/Witness/{$witness}", '/'));
        $ofADeveloper = new CoreSettings([...$chosen, 'ENVIRONMENT' => 'local']);
        $this->commands = [
            ...CompositionRoot::commands($settings, $project),
            ...array_intersect_key(CompositionRoot::commands($ofADeveloper, $project), ['migrate' => true]),
        ];
        $this->command('migrate');
        $this->fileStore = new MemoryFileStore();
        $substitutes = self::withFileStore($this->fileStore);
        $this->app = new CompositionRoot($settings, $project, $substitutes)->app(Steps::ofAStart());
    }

    private static function withFileStore(MemoryFileStore $fileStore): Substitutes
    {
        $real = Substitutes::none(new SystemClock());

        return new Substitutes($real->clock, $real->engine, $real->calls, null, [], [], $fileStore);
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
            IncomingBody::of($body),
            '203.0.113.7',
        ), Steps::ofARequest());
    }
}
