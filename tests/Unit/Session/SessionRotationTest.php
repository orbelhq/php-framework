<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Session;

use Orbel\Cache\Cache;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Orbel\Session\CachedSessions;
use Orbel\Session\Session;
use Orbel\Session\Sessions;
use Orbel\Tests\Fixtures\MemorySessions;
use Orbel\Tests\Fixtures\Processes;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A token is rotated once, so that a leaked token never opens a second session beside that of its owner.
 */
final class SessionRotationTest extends TestCase
{
    private MemorySessions $store;

    private Sessions $sessions;

    private Session $old;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new MemorySessions();
        $this->sessions = new Sessions($this->store);
        $this->old = $this->sessions->start('7', ['name' => 'Ada']);
    }

    public function testRotationGivesANewTokenAndEndsTheOldOne(): void
    {
        $new = $this->sessions->rotate($this->old);

        self::assertNotSame($this->old->token, $new->token);
        self::assertNull($this->sessions->find($this->old->token));
        self::assertEquals($new, $this->sessions->find($new->token));
        self::assertSame(['7', ['name' => 'Ada']], [$new->account, $new->values]);
    }

    public function testASecondRotationIsRefusedAndLeavesTheSessionOfTheFirst(): void
    {
        $new = $this->sessions->rotate($this->old);
        $error = $this->failure();

        self::assertInstanceOf(HttpException::class, $error);
        self::assertSame([401, 'The token is invalid or expired.'], [$error->status, $error->getMessage()]);
        self::assertStringStartsWith('Bearer error="invalid_token"', $error->headers['WWW-Authenticate'] ?? '');
        self::assertSame(['session.' . hash('sha256', $new->token)], array_keys($this->store->values));
    }

    public function testTheRequestThatLosesTheRaceGetsNoSession(): void
    {
        $this->store->isRaced = true;

        self::assertInstanceOf(HttpException::class, $this->failure());
        self::assertSame([], $this->store->values);
    }

    public function testAFailedWriteKeepsTheOldSession(): void
    {
        $this->store->refusesWrites = true;

        self::assertSame('No space left.', $this->failure()->getMessage());
        self::assertEquals($this->old, $this->sessions->find($this->old->token));
    }

    public function testARotationThatCannotEndTheOldSessionIsReportedAndKeepsIt(): void
    {
        $this->store->refusesDeletes = true;

        self::assertSame('Read-only disk.', $this->failure()->getMessage());
        self::assertEquals($this->old, $this->sessions->find($this->old->token));
    }

    public function testOneOfManyRequestsAtOnceGetsASession(): void
    {
        $directory = sys_get_temp_dir() . '/orbel-rotations-' . bin2hex(random_bytes(4));
        $token = new Sessions(new CachedSessions(new Cache($directory)))->start('7', [])->token;
        $code = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $store = new Orbel\Session\CachedSessions(new Orbel\Cache\Cache($argv[2]));
            try {
                new Orbel\Session\Sessions($store)->rotate(new Orbel\Session\Session($argv[3], '7', []));
            } catch (Orbel\Http\HttpException $error) {
                exit($error->status === 401 ? 9 : 1);
            }
            PHP;
        $exits = Processes::exits([PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $directory, $token], 8);
        Folders::remove($directory);

        self::assertSame([0, 9, 9, 9, 9, 9, 9, 9], $exits);
    }

    private function failure(): RuntimeException
    {
        try {
            $this->sessions->rotate($this->old);
        } catch (RuntimeException $error) {
            return $error;
        }

        self::fail('The token was rotated.');
    }
}
