<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Session;

use Orbel\Cache\Cache;
use Orbel\Cache\Counter;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Orbel\Session\Session;
use Orbel\Session\Sessions;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\ArrayCounter;
use Orbel\Tests\Fixtures\CountingCache;
use Orbel\Tests\Fixtures\Processes;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;

/**
 * A token is rotated once, so that a leaked token never opens a second session beside that of its owner.
 */
final class SessionRotationTest extends TestCase
{
    private string $directory;

    private CountingCache $cache;

    private Sessions $sessions;

    private Session $old;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-rotations-' . bin2hex(random_bytes(4));
        $this->cache = new CountingCache();
        $this->sessions = new Sessions($this->cache)->counting(new ArrayCounter());
        $this->old = $this->sessions->start(['user_id' => 7]);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testASecondRotationIsRefusedAndLeavesTheSessionOfTheFirst(): void
    {
        $new = $this->sessions->rotate($this->old);
        $error = $this->refusal();

        self::assertSame([401, 'The token is invalid or expired.'], [$error->status, $error->getMessage()]);
        self::assertStringStartsWith('Bearer error="invalid_token"', $error->headers['WWW-Authenticate'] ?? '');
        self::assertSame(['session.' . hash('sha256', $new->token)], $this->cache->keys());
    }

    public function testTheRotationsOfEachSessionAreCountedApart(): void
    {
        $other = $this->sessions->start(['user_id' => 8]);
        $this->sessions->rotate($this->old);

        self::assertSame(['user_id' => 8], $this->sessions->rotate($other)->values);
    }

    public function testAFailedWriteDoesNotCountAsARotation(): void
    {
        $this->cache->refusesWrites = true;
        self::assertSame(500, $this->refusal()->status);
        $this->cache->refusesWrites = false;

        self::assertSame(['user_id' => 7], $this->sessions->rotate($this->old)->values);
    }

    public function testASecondRotationEndsAnOldSessionThatTheFirstCouldNotEnd(): void
    {
        $this->cache->refusesDeletes = true;
        self::assertSame(500, $this->refusal()->status);
        $this->cache->refusesDeletes = false;

        self::assertSame(401, $this->refusal()->status);
        self::assertNull($this->sessions->find($this->old->token));
    }

    public function testTheApplicationCountsTheRotationsOfItsSessions(): void
    {
        $container = Api::with()->container;
        $container->instance(CacheInterface::class, $this->cache);
        $container->instance(Counter::class, new ArrayCounter());
        $sessions = $container->make(Sessions::class);
        $sessions->rotate($this->old);

        $this->expectExceptionObject(new HttpException(401, 'The token is invalid or expired.'));
        $sessions->rotate($this->old);
    }

    public function testOneOfManyRequestsAtOnceGetsASession(): void
    {
        $token = new Sessions(new Cache($this->directory))->start(['user_id' => 7])->token;
        $code = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $cache = new Orbel\Cache\Cache($argv[2]);
            $sessions = new Orbel\Session\Sessions($cache)->counting($cache);
            try {
                $sessions->rotate(new Orbel\Session\Session($argv[3], ['user_id' => 7]));
            } catch (Orbel\Http\HttpException $error) {
                exit($error->status === 401 ? 9 : 1);
            }
            PHP;
        $command = [PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $this->directory, $token];

        self::assertSame([0, 9, 9, 9, 9, 9, 9, 9], Processes::exits($command, 8));
    }

    private function refusal(): HttpException
    {
        try {
            $this->sessions->rotate($this->old);
        } catch (HttpException $error) {
            return $error;
        }

        self::fail('The token was rotated twice.');
    }
}
