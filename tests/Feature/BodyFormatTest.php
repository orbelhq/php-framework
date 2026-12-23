<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\ShopTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The formats and the codings of a body that a route reads, and what it says of the others (RFC 9110 §15.5.16).
 */
final class BodyFormatTest extends ShopTestCase
{
    #[TestWith(['application/json'])]
    #[TestWith(['Application/JSON; charset=utf-8'])]
    #[TestWith(['application/vnd.shop.v1+json'])]
    public function testAJsonBodyIsRead(string $type): void
    {
        $this->createDune();

        $this->change(['Content-Type' => $type])->assertOk()->assertJsonPath('data.title', 'Dune I');
    }

    #[TestWith(['application/json-patch+json'])]
    #[TestWith(['application/merge-patch+json'])]
    #[TestWith(['Application/Merge-Patch+JSON; charset=utf-8'])]
    #[TestWith(['text/plain'])]
    public function testAPatchInAnotherFormatIsToldTheOneThatIsRead(string $type): void
    {
        $this->createDune();

        $this->change(['Content-Type' => $type])
            ->assertStatus(415)
            ->assertHeader('Accept-Patch', 'application/json');
    }

    public function testOnlyAPatchIsToldThePatchFormats(): void
    {
        $this->client()->send(new ServerRequest('POST', '/v1/books', ['Content-Type' => 'text/plain']))
            ->assertStatus(415)
            ->assertHeader('Accept-Patch', '');
    }

    #[TestWith(['gzip'])]
    #[TestWith(['identity, br'])]
    public function testACompressedBodyIsRefusedWithTheCodingThatIsRead(string $coding): void
    {
        $this->createDune();

        $this->change(['Content-Type' => 'application/json', 'Content-Encoding' => $coding])
            ->assertStatus(415)
            ->assertHeader('Accept-Encoding', 'identity')
            ->assertHeader('Accept-Patch', '');
    }

    #[TestWith(['application/json; charset=iso-8859-1'])]
    #[TestWith(['application/json;Charset = "UTF-16"'])]
    #[TestWith(['application/json; charset=utf-8859'])]
    public function testABodyInAnotherCharsetIsRefused(string $type): void
    {
        $this->createDune();

        $this->change(['Content-Type' => $type])
            ->assertStatus(415)
            ->assertJsonPath('detail', 'Send the body in UTF-8.');
    }

    #[TestWith(['application/json; charset="UTF-8"; version=1'])]
    #[TestWith(['application/json; charset=us-ascii'])]
    #[TestWith(['application/json; profile="a; charset=latin1"'])]
    public function testUtf8IsReadUnderEachOfItsNames(string $type): void
    {
        $this->createDune();

        $this->change(['Content-Type' => $type])->assertOk();
    }

    #[TestWith([''])]
    #[TestWith(['Identity'])]
    public function testABodyWithoutACodingIsRead(string $coding): void
    {
        $this->createDune();

        $this->change(['Content-Type' => 'application/json', 'Content-Encoding' => $coding])->assertOk();
    }

    /**
     * @param array<string, string> $headers
     */
    private function change(array $headers): TestResponse
    {
        return $this->client()->send(
            new ServerRequest('PATCH', self::DUNE, $headers)->withBody(Stream::create('{"title":"Dune I"}')),
        );
    }
}
