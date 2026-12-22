<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use InvalidArgumentException;
use Nyholm\Psr7\Response;
use Orbel\Routing\VersionPolicy;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class VersionPolicyTest extends TestCase
{
    private string $timezone;

    #[Override]
    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Pacific/Kiritimati');
    }

    #[Override]
    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    public function testTheDatesOfTheConfigAreMidnightUtcWhateverTheTimezoneOfTheServer(): void
    {
        $policy = new VersionPolicy();
        $policy->deprecateFromConfig([1 => ['deprecation' => '2026-12-19', 'sunset' => '2027-07-01']]);

        $response = $policy->decorate(new Response(), 1);

        self::assertSame('@1797638400', $response->getHeaderLine('Deprecation'));
        self::assertSame('Thu, 01 Jul 2027 00:00:00 GMT', $response->getHeaderLine('Sunset'));
    }

    public function testASunsetCanBeTheDayOfTheDeprecation(): void
    {
        $policy = new VersionPolicy();
        $policy->deprecateFromConfig([1 => ['deprecation' => '2026-12-19', 'sunset' => '2026-12-19']]);

        $response = $policy->decorate(new Response(), 1);

        self::assertSame('Sat, 19 Dec 2026 00:00:00 GMT', $response->getHeaderLine('Sunset'));
    }

    public function testAVersionWithoutSunsetHasNoSunsetHeader(): void
    {
        $policy = new VersionPolicy();
        $policy->deprecateFromConfig([1 => ['deprecation' => '2026-12-19', 'sunset' => null]]);
        $policy->deprecateFromConfig(null);

        $response = $policy->decorate(new Response(), 1);

        self::assertSame('@1797638400', $response->getHeaderLine('Deprecation'));
        self::assertFalse($response->hasHeader('Sunset'));
    }

    #[TestWith([[1 => ['deprecation' => 'soon']]])]
    #[TestWith([[1 => ['sunset' => '2027-07-01']]])]
    #[TestWith([[1 => ['deprecation' => '2026-12-19', 'sunset' => '2027-02-30']]])]
    #[TestWith([[1 => ['deprecation' => '2026-12-19', 'sunset' => 'tomorrow']]])]
    #[TestWith([[1 => ['deprecation' => '2026-12-19', 'sunset' => 20270701]]])]
    #[TestWith([[1 => ['deprecation' => '2026-12-19', 'sunset' => '2026-12-18']]])]
    #[TestWith([[1 => '2026-12-19']])]
    #[TestWith([['v1' => ['deprecation' => '2026-12-19']]])]
    #[TestWith(['2026-12-19'])]
    public function testAConfigThatIsNotVersionsWithDatesStopsTheApplication(mixed $deprecated): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Write config/versions.php as 'deprecated' => [1 => ['deprecation' =>");
        new VersionPolicy()->deprecateFromConfig($deprecated);
    }

    public function testAnObjectInPlaceOfTheVersionsStopsTheApplication(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new VersionPolicy()->deprecateFromConfig(new stdClass());
    }

    #[TestWith([null])]
    #[TestWith(['2026-12-19'])]
    #[TestWith([['sunset' => '2027-07-01']])]
    #[TestWith([['deprecation' => '2027-02-30']])]
    #[TestWith([['deprecation' => '2026-12-19', 'sunset' => 'tomorrow']])]
    #[TestWith([['deprecation' => '2026-12-19', 'sunset' => '2026-12-18']])]
    #[TestWith([['deprecation' => '2026-12-19', 'sunset' => 20270701]])]
    public function testAnEntryThatIsNotADeprecationWithALaterSunsetHasNoDates(mixed $entry): void
    {
        self::assertNull(self::datesOf($entry));
    }

    public function testTheDatesOfAnEntryAreItsDeprecationAndASunsetNotBeforeIt(): void
    {
        $sameDay = ['deprecation' => '2026-12-19', 'sunset' => '2026-12-19'];

        self::assertSame(['2026-12-19', '2026-12-19'], self::datesOf($sameDay));
        self::assertSame(['2026-12-19', null], self::datesOf(['deprecation' => '2026-12-19']));
        self::assertSame(['2026-12-19', null], self::datesOf(['deprecation' => '2026-12-19', 'sunset' => null]));
    }

    /**
     * @return array{string, ?string}|null
     */
    private static function datesOf(mixed $entry): ?array
    {
        $dates = VersionPolicy::datesOf($entry);

        return $dates === null ? null : [$dates['deprecation']->format('Y-m-d'), $dates['sunset']?->format('Y-m-d')];
    }
}
