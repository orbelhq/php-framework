<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use InvalidArgumentException;
use Nyholm\Psr7\Response;
use Orbel\Routing\Deprecation;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DeprecationTest extends TestCase
{
    public function testWithoutADayThatItStopsThereIsNoSunset(): void
    {
        $response = new Deprecation('2027-01-01', null)->announce(new Response());

        self::assertSame(['Deprecation' => ['@1798761600']], $response->getHeaders());
    }

    public function testItMayStopTheSameDay(): void
    {
        $response = new Deprecation('2027-01-01', '2027-01-01')->announce(new Response());

        self::assertSame('Fri, 01 Jan 2027 00:00:00 GMT', $response->getHeaderLine('Sunset'));
    }

    public function testAPageExplainsTheEnd(): void
    {
        $url = 'https://example.com/v1-ends';
        $given = new Response(200, ['Link' => '</v1>; rel="self"']);
        $plain = new Deprecation('2027-01-01', null);
        $deprecated = $plain->explainedBy($url)->announce($given);
        $ending = new Deprecation('2027-01-01', '2027-07-01')->explainedBy($url)->announce($given);

        self::assertSame(['</v1>; rel="self"'], $plain->announce($given)->getHeader('Link'));
        self::assertSame(
            ['</v1>; rel="self"', sprintf('<%s>; rel="deprecation"', $url)],
            $deprecated->getHeader('Link'),
        );
        self::assertSame(sprintf('<%s>; rel="deprecation sunset"', $url), $ending->getHeader('Link')[1] ?? '');
    }

    #[TestWith(['example.com'])]
    #[TestWith(['https://example.com/a>b'])]
    #[TestWith(["https://example.com/\n"])]
    public function testALinkThatIsNoUrlStopsTheStart(string $url): void
    {
        $message = sprintf('"%s" is not a link: write it https://...', $url);
        $this->expectExceptionObject(new InvalidArgumentException($message));

        new Deprecation('2027-01-01', null)->explainedBy($url);
    }

    #[TestWith(['2027-02-30', null, '"2027-02-30" is not a date: write it 2027-07-01.'])]
    #[TestWith(['2027-01-02', '2027-01-01', 'A version stops answering after it is deprecated, not before.'])]
    public function testAWrongDayStopsTheStart(string $since, ?string $sunset, string $message): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($message));

        new Deprecation($since, $sunset);
    }
}
