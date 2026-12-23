<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Codec\Json;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;

/**
 * A response read in tests: status, headers and decoded JSON, with assertions that return the response, so
 * they chain: `$this->get('/v1/users/1')->assertOk()->assertJsonPath('data.name', 'Ada')`.
 */
final readonly class TestResponse
{
    public function __construct(public ResponseInterface $response) {}

    public function status(): int
    {
        return $this->response->getStatusCode();
    }

    public function header(string $name): string
    {
        return $this->response->getHeaderLine($name);
    }

    /**
     * @return array<mixed>
     */
    public function json(): array
    {
        $body = (string) $this->response->getBody();

        return $body === '' ? [] : Json::decode($body);
    }

    public function assertStatus(int $status): self
    {
        $body = (string) $this->response->getBody();
        $message = sprintf('Expected status %d, got %d: %s', $status, $this->status(), $body);
        Assert::assertSame($status, $this->status(), $message);

        return $this;
    }

    public function assertOk(): self
    {
        return $this->assertStatus(200);
    }

    public function assertCreated(): self
    {
        return $this->assertStatus(201);
    }

    public function assertNoContent(): self
    {
        return $this->assertStatus(204);
    }

    public function assertNotFound(): self
    {
        return $this->assertStatus(404);
    }

    public function assertUnprocessable(): self
    {
        return $this->assertStatus(422);
    }

    /**
     * Expects `422`, with this field among those that are wrong: `->assertInvalid('email')`.
     */
    public function assertInvalid(string $field): self
    {
        $errors = $this->assertUnprocessable()->json()['errors'] ?? [];
        Assert::assertIsArray($errors);
        Assert::assertArrayHasKey($field, $errors);

        return $this;
    }

    /**
     * @param array<mixed> $expected the whole decoded body
     */
    public function assertJson(array $expected): self
    {
        Assert::assertSame($expected, $this->json());

        return $this;
    }

    /**
     * @param string $path keys joined by dots, such as `data.email` or `data.0.id`
     */
    public function assertJsonPath(string $path, mixed $expected): self
    {
        $value = $this->json();

        foreach (explode('.', $path) as $key) {
            Assert::assertIsArray($value, sprintf('No "%s" in the JSON body.', $path));
            Assert::assertArrayHasKey($key, $value, sprintf('No "%s" in the JSON body.', $path));
            $value = $value[$key];
        }

        Assert::assertSame($expected, $value);

        return $this;
    }

    public function assertHeader(string $name, string $expected): self
    {
        Assert::assertSame($expected, $this->header($name), sprintf('Header %s', $name));

        return $this;
    }
}
