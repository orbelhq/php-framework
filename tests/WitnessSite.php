<?php

declare(strict_types=1);

namespace Orbel\Tests;

use Orbel\CompositionRoot;
use Orbel\Config\Settings;
use Orbel\Discovery\ProjectFolder;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Outcome;
use Orbel\Tests\Persistence\TestDatabase;
use RuntimeException;

/** A witness, with the core that a server starts. */
final readonly class WitnessSite
{
    private App $app;

    /** @param array<string, string> $given the settings that this test chooses */
    public function __construct(string $witness, TestDatabase $database, array $given = [])
    {
        $settings = new Settings([
            'DATABASE_URL' => $database->address,
            'SESSIONS_PER_USER' => '3',
            'REQUESTS_PER_MINUTE' => '1000000',
            'SIGN_INS_PER_IP' => '7000',
            ...$given,
        ]);
        $project = new ProjectFolder(__DIR__ . "/Witness/{$witness}");
        $commands = CompositionRoot::commands($settings, $project);
        ($commands['migrate'] ?? throw new RuntimeException())()->run([], static function (): void {});
        $this->app = new CompositionRoot($settings, $project)->app();
    }

    /** @param array<string, string> $headers the names are in lower case */
    public function call(string $request, string $body = '', array $headers = []): Outcome
    {
        return $this->app->handle(new Request(
            (string) strstr($request, ' ', before_needle: true),
            ltrim((string) strstr($request, ' ')),
            ['content-type' => 'application/json', ...$headers],
            static fn(): string => $body,
            '203.0.113.7',
        ));
    }
}
