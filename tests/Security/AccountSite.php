<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Security\Password;
use Orbel\Tests\Cache\TestRedis;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use RuntimeException;

/** The witness that has users, with the core that a server starts. */
final readonly class AccountSite
{
    public const string PASSWORD = 'a password of Ada';

    public const string NOTE = '{"text":"hello"}';

    private WitnessSite $site;

    /** @param array<string, string> $settings */
    private function __construct(public TestDatabase $database, string $witness, array $settings = [])
    {
        $this->site = new WitnessSite($witness, $database, $settings);
    }

    public static function withUsers(string $server, string ...$names): self
    {
        $site = new self(TestDatabase::empty($server), 'accounts', ['IDEMPOTENCY_STORE' => 'database']);
        $site->add(...$names);

        return $site;
    }

    public static function inRedis(TestRedis $redis, string ...$names): self
    {
        $settings = ['SESSION_STORE' => 'redis', 'REDIS_URL' => $redis->url];
        $site = new self(TestDatabase::empty('sqlite:'), 'accounts', $settings);
        $site->add(...$names);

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

    public static function token(OutgoingResponse $signIn): string
    {
        $content = $signIn->content;
        $token = ((array) json_decode($content, true, 512, JSON_THROW_ON_ERROR))['token'] ?? null;

        return is_string($token) ? $token : throw new RuntimeException($content);
    }

    public function trySignIn(string $name, string $password, string $deviceName = ''): OutgoingResponse
    {
        $body = ['email' => "{$name}@example.com", 'password' => $password, 'deviceName' => $deviceName];

        return $this->call('POST /v1/sessions', json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function writeNote(string $token, string $key): OutgoingResponse
    {
        $headers = ['authorization' => "Bearer {$token}", 'idempotency-key' => $key];

        return $this->site->call('POST /v1/notes', self::NOTE, $headers);
    }

    public function call(string $request, string $body = '', string $token = ''): OutgoingResponse
    {
        return $this->site->call($request, $body, $token === '' ? [] : ['authorization' => "Bearer {$token}"]);
    }

    public function status(string $request, string $token = ''): int
    {
        return $this->call($request, '', $token)->status;
    }

    /** @return list<array<mixed>> the sessions that this token shows */
    public function sessions(string $token): array
    {
        return $this->page('', $token)[0];
    }

    /** @return array{list<array<mixed>>, string} the sessions, then the next cursor */
    public function page(string $query, string $token): array
    {
        $content = $this->call("GET /v1/sessions?{$query}", '', $token)->content;
        $page = (array) json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        $cursor = $page['nextCursor'] ?? '';

        return [
            array_values(array_filter((array) ($page['items'] ?? []), is_array(...))),
            is_string($cursor) ? $cursor : '',
        ];
    }

    private function add(string ...$names): void
    {
        $hash = Password::hash(self::PASSWORD);
        $columns = '(id, email, password_hash, role, version)';

        foreach ($names as $name) {
            $values = "('{$name}', '{$name}@example.com', '{$hash}', 'member', 1)";
            $this->database->prepare("INSERT INTO users {$columns} VALUES {$values}");
        }
    }
}
