<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\Breaker;
use Orbel\Http\Client\ServiceNames;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Tests\Observability\ProgramPage;
use Override;
use PHPUnit\Framework\TestCase;

final class BreakerTest extends TestCase
{
    private const string SHOP = 'shop.example.com:443';

    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    public function testLetsFourFailuresInARowPass(): void
    {
        $breaker = self::after(4);

        $breaker->letThrough(self::SHOP, self::SHOP);

        self::assertFalse($breaker->isOpen(self::SHOP));
    }

    public function testStopsCallingAfterFiveFailuresInARow(): void
    {
        $breaker = self::after(5);

        $refusal = Answers::failureOf(static fn(): null => $breaker->letThrough(self::SHOP, 'The shop'));

        self::assertInstanceOf(ServiceUnavailable::class, $refusal);
        self::assertSame('The shop does not work. It is not called for now.', $refusal->getMessage());
        self::assertTrue($refusal->isPaused);
    }

    public function testSaysHowLongThePauseStillLasts(): void
    {
        $breaker = self::after(5);
        usleep(1_100_000);

        $refusal = Answers::failureOf(static fn(): null => $breaker->letThrough(self::SHOP, self::SHOP));

        self::assertInstanceOf(ServiceUnavailable::class, $refusal);
        self::assertGreaterThan(20, $refusal->retryAfter);
        self::assertLessThan(30, $refusal->retryAfter);
    }

    public function testNeverMakesThePauseLongerForACallThatFailsLate(): void
    {
        $breaker = self::after(5, new Breaker(secondsOfAPause: 2));
        usleep(1_100_000);
        $breaker->noteFailure(self::SHOP);
        usleep(1_900_000);

        $breaker->letThrough(self::SHOP, self::SHOP);

        self::assertTrue($breaker->isOpen(self::SHOP));
    }

    public function testRemembersAStoppedServiceAfterItsLastFailure(): void
    {
        apcu_store('orbel:failures:' . self::SHOP, 5, 2);
        usleep(1_100_000);
        new Breaker()->noteFailure(self::SHOP);
        usleep(2_100_000);

        self::assertTrue(new Breaker()->isOpen(self::SHOP));
    }

    public function testLetsOnlyOneOfSeveralCallsAtOnceTry(): void
    {
        $breaker = self::after(5, new Breaker(secondsOfAPause: 1));
        self::waitForTheEnd();

        $children = array_map(static fn(int $number): int => self::tryInAnotherProgram($breaker), range(1, 6));

        self::assertCount(1, array_filter($children, self::wentThrough(...)));
    }

    public function testStartsAgainFromZeroAfterAnAnswer(): void
    {
        $breaker = self::after(4);
        $breaker->noteAnswer(self::SHOP);
        $breaker->noteFailure(self::SHOP);

        self::assertFalse($breaker->isOpen(self::SHOP));
    }

    public function testKeepsCallingAnotherService(): void
    {
        self::assertFalse(self::after(5)->isOpen('shop.example.com:8443'));
    }

    public function testLetsOneCallTryAfterThePause(): void
    {
        $breaker = self::after(5, new Breaker(secondsOfAPause: 1));
        self::waitForTheEnd();

        $breaker->letThrough(self::SHOP, self::SHOP);

        self::assertInstanceOf(
            ServiceUnavailable::class,
            Answers::failureOf(static fn(): null => $breaker->letThrough(self::SHOP, self::SHOP)),
        );
    }

    public function testCallsAgainAsUsualWhenTheTryWorks(): void
    {
        $breaker = self::after(5, new Breaker(secondsOfAPause: 1));
        self::waitForTheEnd();
        $breaker->letThrough(self::SHOP, self::SHOP);

        $breaker->noteAnswer(self::SHOP);

        self::assertFalse($breaker->isOpen(self::SHOP));
    }

    public function testSaysWhichServicesAreNotCalled(): void
    {
        self::after(5)->noteAnswer('[2001:db8::1]:8443');
        array_map(new ServiceNames()->keep(...), [self::SHOP, '[2001:db8::1]:8443']);

        $text = ProgramPage::text(new Breaker()->measure(...));

        $shown = 'http_client_breaker_open{server_address=';
        self::assertStringContainsString("{$shown}\"shop.example.com\",server_port=\"443\"} 1\n", $text);
        self::assertStringContainsString("{$shown}\"2001:db8::1\",server_port=\"8443\"} 0\n", $text);
    }

    public function testShowsTogetherTheServicesWithoutAName(): void
    {
        $breaker = new Breaker(names: new ServiceNames(most: 1));
        array_map($breaker->noteAnswer(...), ['a.example:443', 'b.example:443', 'z.example:443']);
        self::after(5, $breaker);
        array_map($breaker->noteAnswer(...), ['c.example:443', 'y.example:443']);
        new ServiceNames(most: 1)->keep('a.example:443');

        $text = ProgramPage::text($breaker->measure(...));

        self::assertStringContainsString("{server_address=\"a.example\",server_port=\"443\"} 0\n", $text);
        self::assertStringContainsString("{server_address=\"_OTHER\",server_port=\"\"} 1\n", $text);
    }

    private static function after(int $failures, Breaker $breaker = new Breaker()): Breaker
    {
        array_map(static fn(int $number): null => $breaker->noteFailure(self::SHOP), range(1, $failures));

        return $breaker;
    }

    /** @return int the number of the program, that stops itself with one signal or the other */
    private static function tryInAnotherProgram(Breaker $breaker): int
    {
        $child = pcntl_fork();

        if ($child !== 0) {
            return $child;
        }

        $signal = SIGKILL;

        try {
            $breaker->letThrough(self::SHOP, self::SHOP);
        } catch (ServiceUnavailable) {
            $signal = SIGTERM;
        }

        posix_kill(posix_getpid(), $signal);
        exit(1);
    }

    private static function wentThrough(int $child): bool
    {
        pcntl_waitpid($child, $status);

        return is_int($status) && pcntl_wtermsig($status) === SIGKILL;
    }

    private static function waitForTheEnd(): void
    {
        usleep(2_100_000);
    }
}
