<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Log;

use Orbel\Container\Container;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Log\Logger;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class LoggerTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-logger-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->file);
    }

    #[Test]
    public function itWritesOneLinePerMessageWithItsContext(): void
    {
        $logger = new Logger('debug', $this->file);

        $logger->info('User {id} created', ['id' => 3, 'email' => 'ada@example.com']);
        $logger->warning('Disk almost full');

        $lines = file($this->file, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertMatchesRegularExpression(
            '#^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} INFO User 3 created \{"email":"ada@example.com"\}$#',
            $lines[0],
        );
        self::assertStringEndsWith(' WARNING Disk almost full', $lines[1]);
    }

    #[Test]
    public function aLineThatCannotBeWrittenGoesToTheLogOfPhp(): void
    {
        mkdir($this->file);
        $phpLog = $this->file . '/php.log';
        $previous = ini_set('error_log', $phpLog);

        try {
            new Logger('debug', $this->file)->error('Payment failed');
        } finally {
            ini_set('error_log', (string) $previous);
        }

        self::assertStringContainsString(
            sprintf('Cannot write "%s": file_put_contents(%1$s): Failed to open stream: Is a directory: ', $this->file),
            Files::contents($phpLog),
        );
        self::assertStringContainsString(' ERROR Payment failed', Files::contents($phpLog));
    }

    #[Test]
    public function aValueCannotWriteALineOfItsOwn(): void
    {
        $logger = new Logger('debug', $this->file);

        $logger->info("User {name} created\r", ['name' => "x\n2026-01-01 00:00:00 ERROR forged\t\x1b[31m"]);

        $lines = file($this->file, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertCount(1, $lines);
        self::assertStringEndsWith(
            ' INFO User x\n2026-01-01 00:00:00 ERROR forged\t\x1b[31m created\r',
            $lines[0],
        );
    }

    #[Test]
    public function aUnicodeControlLineBreakOrDirectionIsEscapedButNotAnAccent(): void
    {
        $logger = new Logger('debug', $this->file);

        $logger->info("Zoé\u{9b}31m\u{2028}ERROR forged\u{202e}\u{2066} – “ok”");

        self::assertStringEndsWith(
            ' INFO Zoé\xc2\x9b31m\xe2\x80\xa8ERROR forged\xe2\x80\xae\xe2\x81\xa6 – “ok”' . "\n",
            (string) file_get_contents($this->file),
        );
    }

    #[Test]
    public function aMessageThatIsNotUtf8HasItsBytesEscaped(): void
    {
        new Logger('debug', $this->file)->info("Hello\x9b31m\x85\n");

        self::assertStringEndsWith(
            ' INFO Hello\x9b31m\x85\n' . "\n",
            (string) file_get_contents($this->file),
        );
    }

    #[Test]
    public function aMarkThatHidesOrTurnsTheTextIsEscaped(): void
    {
        new Logger('debug', $this->file)->info("a\u{61c}b\u{200b}c\u{200e}d\u{200f}e\u{feff}");

        self::assertStringEndsWith(
            ' INFO a\xd8\x9cb\xe2\x80\x8bc\xe2\x80\x8ed\xe2\x80\x8fe\xef\xbb\xbf' . "\n",
            (string) file_get_contents($this->file),
        );
    }

    #[Test]
    public function aValueThatIsNotUtf8IsStillWritten(): void
    {
        $error = new RuntimeException("Bad name \xff");

        new Logger('debug', $this->file)->error('Import failed', ['file' => "a\xffb", 'exception' => $error]);

        $log = (string) file_get_contents($this->file);
        self::assertStringContainsString("\"file\":\"a\u{fffd}b\"", $log);
        self::assertStringContainsString('"message":"Bad name ', $log);
    }

    #[Test]
    public function itLeavesOutMessagesBelowTheLevel(): void
    {
        $logger = new Logger('warning', $this->file);

        $logger->info('Hidden');
        $logger->error('Shown');

        self::assertStringEndsWith(" ERROR Shown\n", (string) file_get_contents($this->file));
    }

    #[Test]
    public function anUnknownLevelIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Logger('verbose');
    }

    #[Test]
    public function anUnexpectedErrorIsLoggedButAnHttpErrorIsNot(): void
    {
        $client = $this->clientOfAFailingRoute();

        self::assertSame(500, $client->get('/boom')->status());
        self::assertSame(404, $client->get('/missing')->status());
        $log = (string) file_get_contents($this->file);
        self::assertStringContainsString(' ERROR Request failed: RuntimeException: Disk is full {"exception":{', $log);
        self::assertSame(1, substr_count($log, "\n"));
    }

    /**
     * A client of an application that logs to the test file and whose route `/boom` fails.
     */
    private function clientOfAFailingRoute(): TestClient
    {
        $container = new Container();
        $container->instance(LoggerInterface::class, new Logger('debug', $this->file));
        $app = new Application($container);
        $app->routes(self::routes(...));

        return new TestClient($app);
    }

    private static function routes(Router $router): void
    {
        $router->get('/boom', static fn(): never => throw new RuntimeException('Disk is full'));
    }
}
