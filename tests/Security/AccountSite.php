<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\CompositionRoot;
use Orbel\Config\Settings;
use Orbel\Discovery\ProjectFolder;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Outcome;
use Orbel\Security\Password;
use Orbel\Tests\Persistence\TestDatabase;
use RuntimeException;

/** The witness that has users, with the core that a server starts. */
final readonly class AccountSite
{
    public const string PASSWORD = 'a password of Ada';

    private App $app;

    private function __construct(public TestDatabase $database, string $witness)
    {
        $settings = new Settings(['DATABASE_URL' => $database->address, 'SESSIONS_PER_USER' => '3']);
        $project = new ProjectFolder(dirname(__DIR__) . "/Witness/{$witness}");
        $commands = CompositionRoot::commands($settings, $project);
        ($commands['migrate'] ?? throw new RuntimeException())()->run([], static function (): void {});
        $this->app = new CompositionRoot($settings, $project)->app();
    }

    public static function withUsers(string $server, string ...$names): self
    {
        $site = new self(TestDatabase::empty($server), 'accounts');
        $hash = Password::hash(self::PASSWORD);
        $columns = '(id, email, password_hash, version)';

        foreach ($names as $name) {
            $values = "('{$name}', '{$name}@example.com', '{$hash}', 1)";
            $site->database->prepare("INSERT INTO users {$columns} VALUES {$values}");
        }

        return $site;
    }

    public static function withBadges(): self
    {
        return new self(TestDatabase::empty('sqlite:'), 'badges');
    }

    /** @return string the token */
    public function signIn(string $name, string $deviceName = ''): string
    {
        return self::token($this->trySignIn($name, self::PASSWORD, $deviceName));
    }

    public static function token(Outcome $signIn): string
    {
        $content = $signIn->response->content;
        $token = ((array) json_decode($content, true, 512, JSON_THROW_ON_ERROR))['token'] ?? null;

        return is_string($token) ? $token : throw new RuntimeException($content);
    }

    public function trySignIn(string $name, string $password, string $deviceName = ''): Outcome
    {
        $body = ['email' => "{$name}@example.com", 'password' => $password, 'deviceName' => $deviceName];

        return $this->call('POST /v1/sessions', json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function call(string $request, string $body = '', string $token = ''): Outcome
    {
        $method = (string) strstr($request, ' ', before_needle: true);
        $address = ltrim((string) strstr($request, ' '));
        $headers = ['content-type' => 'application/json', 'authorization' => $token === '' ? '' : "Bearer {$token}"];

        $content = static fn(): string => $body;

        return $this->app->handle(new Request($method, $address, $headers, $content, '203.0.113.7'));
    }

    public function status(string $request, string $token = ''): int
    {
        return $this->call($request, '', $token)->response->status;
    }

    /** @return list<array<mixed>> the sessions that this token shows */
    public function sessions(string $token): array
    {
        return $this->page('', $token)[0];
    }

    /** @return array{list<array<mixed>>, string} the sessions, then the next cursor */
    public function page(string $query, string $token): array
    {
        $content = $this->call("GET /v1/sessions?{$query}", '', $token)->response->content;
        $page = (array) json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        $cursor = $page['nextCursor'] ?? '';

        return [
            array_values(array_filter((array) ($page['items'] ?? []), is_array(...))),
            is_string($cursor) ? $cursor : '',
        ];
    }
}
