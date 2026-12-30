<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Orbel\Http\Message\Json;
use SensitiveParameter;

/** @internal */
final readonly class RequestBody
{
    public function __construct(public string $text, public string $type) {}

    /** @param array<mixed> $fields */
    public static function json(#[SensitiveParameter] array $fields): self
    {
        return new self(Json::text($fields), 'application/json');
    }

    /** @param array<string, int|string> $fields */
    public static function form(#[SensitiveParameter] array $fields): self
    {
        return new self(http_build_query($fields), 'application/x-www-form-urlencoded');
    }
}
