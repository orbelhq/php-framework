<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Session;

use Orbel\Http\HttpException;
use Orbel\Session\Sessions;
use Orbel\Tests\Fixtures\MemorySessions;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SessionsTest extends TestCase
{
    private MemorySessions $store;

    private Sessions $sessions;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new MemorySessions();
        $this->sessions = new Sessions($this->store);
    }

    public function testTheStoreNeverHoldsTheToken(): void
    {
        $session = $this->sessions->start('7', ['name' => 'Ada']);

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}\z/', $session->token);
        self::assertSame(['session.' . hash('sha256', $session->token)], array_keys($this->store->values));
        self::assertStringNotContainsString($session->token, json_encode($this->store->values, JSON_THROW_ON_ERROR));
        self::assertNull($this->sessions->find($session->token . 'x'));
        self::assertNull($this->sessions->find(''));
    }

    public function testEverySessionOfAnAccountEndsAtOnceAndTheNextOneOpens(): void
    {
        $phone = $this->sessions->start('7', []);
        $laptop = $this->sessions->start('7', []);
        $other = $this->sessions->start('8', []);
        $this->sessions->endAll('7');
        $next = $this->sessions->start('7', []);

        self::assertNull($this->sessions->find($phone->token));
        self::assertNull($this->sessions->find($laptop->token));
        self::assertEquals($other, $this->sessions->find($other->token));
        self::assertEquals($next, $this->sessions->find($next->token));

        $this->sessions->endAll('7');
        self::assertNull($this->sessions->find($next->token));
    }

    public function testASessionThatEndedWithItsAccountIsNotRotated(): void
    {
        $session = $this->sessions->start('7', []);
        $this->sessions->endAll('7');

        $this->expectExceptionObject(new HttpException(401, 'The token is invalid or expired.'));

        $this->sessions->rotate($session);
    }

    public function testAMarkOutlivesEverySessionWhichLasts400DaysAtMost(): void
    {
        $sessions = new Sessions($this->store, 1_000_000_000);
        $session = $sessions->start('7', []);
        $sessions->endAll('7');

        self::assertSame([34_560_000, 34_646_400], $this->store->lifetimes);
        self::assertStringContainsString('Max-Age=34560000;', $sessions->cookie($session));
    }

    /**
     * @param array<mixed> $stored
     */
    #[TestWith([['user_id' => 7]])]
    #[TestWith([['account' => 7, 'mark' => null, 'values' => []]])]
    #[TestWith([['account' => '7', 'mark' => 1, 'values' => []]])]
    #[TestWith([['account' => '7', 'mark' => null, 'values' => 'Ada']])]
    public function testWhatAnOlderVersionStoredOpensNothing(array $stored): void
    {
        $this->store->set('session.' . hash('sha256', 'token'), $stored, 60);

        self::assertNull($this->sessions->find('token'));
    }
}
