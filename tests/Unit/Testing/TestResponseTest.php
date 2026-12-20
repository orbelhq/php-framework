<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use Nyholm\Psr7\Response;
use Orbel\Testing\TestResponse;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

final class TestResponseTest extends TestCase
{
    public function testAnyStatusCanBeAsserted(): void
    {
        self::assertSame(409, $this->response()->assertStatus(409)->status());
    }

    public function testAnotherBodyFailsTheJsonAssertion(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->response()->assertJson(['data' => ['id' => 2]]);
    }

    public function testAnotherValueFailsTheJsonPathAssertion(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->response()->assertJsonPath('data.id', 2);
    }

    public function testAPathThroughAValueFailsWithTheMissingPath(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('No "data.id.name" in the JSON body.');

        $this->response()->assertJsonPath('data.id.name', 1);
    }

    public function testAnotherHeaderFailsWithItsName(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Header ETag');

        $this->response()->assertHeader('ETag', '"b"');
    }

    private function response(): TestResponse
    {
        return new TestResponse(new Response(409, ['ETag' => '"a"'], '{"data":{"id":1}}'));
    }
}
