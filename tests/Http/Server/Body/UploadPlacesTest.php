<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Body;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\Body\UploadPlaces;
use Orbel\Security\Limits\ConcurrencyLimitReached;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Files\DocumentSite;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UploadPlacesTest extends TestCase
{
    public function testReceivesTwoRequestsOfAnAccountAtOnce(): void
    {
        self::assertSame('received', self::atOnce(['ada', 'ada', 'tom'])());
    }

    public function testRefusesTheThirdOneOfAnAccount(): void
    {
        try {
            self::atOnce(['ada', 'ada', 'ada'])();
            self::fail('The third one is received.');
        } catch (Problem $refused) {
            $answer = $refused->response();
            self::assertSame([429, 'too_many_requests'], [$answer->status, $answer->errorCode]);
            self::assertSame('1', $answer->headers['Retry-After'] ?? '');
        }

        self::assertSame('received', self::atOnce(['ada', 'ada'])());
    }

    public function testRefusesTheThirdOneBeforeReadingIt(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $upload = static fn(): string => $site->upload('POST /v1/documents', 'not a form')->errorCode;

        self::assertSame(['invalid_form', 'too_many_requests'], [$upload(), self::atOnce(['ada', 'ada'], $upload)()]);
    }

    public function testFreesThePlaceOfAKilledRequestAfterItsTimeout(): void
    {
        $place = 'orbel:upload:1:' . hash('xxh128', 'ada');

        $seconds = self::places()->during(
            self::caller('ada'),
            static fn(): mixed => apcu_key_info($place)['ttl'] ?? null,
        );

        self::assertSame(15, $seconds);
    }

    public function testCountsNoAccountForVisitors(): void
    {
        self::assertSame('received', self::atOnce(array_fill(0, 8, ''))());
    }

    public function testRefusesTheNinthOneOfAServer(): void
    {
        $this->expectException(ConcurrencyLimitReached::class);

        self::atOnce(array_fill(0, 9, ''))();
    }

    public function testFreesThePlaceOfARequestThatFails(): void
    {
        $sentences = array_map(self::failure(...), range(1, 3));

        self::assertSame(array_fill(0, 3, 'The caller left.'), $sentences);
    }

    private static function failure(): string
    {
        try {
            return self::places()->during(
                self::caller('ada'),
                static fn(): never => throw new RuntimeException('The caller left.'),
            );
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }
    }

    /**
     * @param list<string> $accounts each one begins before the previous one ends
     * @param ?Closure(): string $last what runs while they all do
     * @return Closure(): string
     */
    private static function atOnce(array $accounts, ?Closure $last = null): Closure
    {
        return array_reduce(
            $accounts,
            static fn(Closure $others, string $account): Closure
                => static fn(): string => self::places()->during(self::caller($account), $others),
            $last ?? static fn(): string => 'received',
        );
    }

    private static function places(): UploadPlaces
    {
        return new UploadPlaces(timeoutSeconds: 10);
    }

    private static function caller(string $account): Caller
    {
        return new Caller(new MovingClock()->now(), $account);
    }
}
