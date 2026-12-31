<?php

declare(strict_types=1);

namespace Orbel\Observability\Export;

use InvalidArgumentException;
use SensitiveParameter;
use Uri\WhatWg\Url;

/**
 * Where the failures go, as `SENTRY_DSN` says it: https://develop.sentry.dev/sdk/foundations/transport/authentication/
 *
 * @internal
 */
final readonly class SentryAddress
{
    private function __construct(public string $url, #[SensitiveParameter] private string $key) {}

    public static function of(#[SensitiveParameter] string $given): self
    {
        $address = Url::parse($given);
        $hasProject = preg_match('#\A(.*)/([^/]+)/?\z#', $address?->getPath() ?? '', $part) === 1;

        if ($address === null || !$hasProject || ($address->getUsername() ?? '') === '') {
            throw new InvalidArgumentException(
                'SENTRY_DSN is written like https://key@sentry.example.com/42. '
                . 'The settings of your project give it, in Sentry or in GlitchTip (O23).',
            );
        }

        $url = $address->withUsername(null)->withPassword(null)->withQuery(null)->withFragment(null)
            ->withPath("{$part[1]}/api/{$part[2]}/envelope/");

        return new self($url->toAsciiString(), $address->getUsername());
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return ['X-Sentry-Auth' => "Sentry sentry_version=7, sentry_key={$this->key}"];
    }
}
