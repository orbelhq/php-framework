<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * The body of a response that a browser cannot run: served with `nosniff`, and as HTML or XML only under a
 * `Content-Security-Policy` that runs no script but its own. Its bytes are sent unchanged.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class InertBody
{
    /** Types a browser renders as a document that can run scripts; any `+xml` type too, such as SVG or XHTML. */
    private const array ACTIVE = ['text/html', 'text/xml', 'application/xml', 'text/xsl', 'text/rdf'];

    /** The sources of a script that the response itself chose. */
    private const string OWN_SCRIPT = "/^'(none|self|(nonce|sha(256|384|512))-[a-z0-9+\/_-]+={0,2})'\z/i";

    /** The directives a browser reads for the scripts of elements and of attributes, each with its fallbacks. */
    private const array SCRIPTS = [
        ['script-src-elem', 'script-src', 'default-src'],
        ['script-src-attr', 'script-src', 'default-src'],
    ];

    private StreamInterface $body;

    /**
     * @throws UnsafeBodyException when a browser could run the body
     */
    public function __construct(ResponseInterface $response)
    {
        $this->body = $response->getBody();

        if ($this->body->getSize() === 0) {
            return;
        }

        if (strtolower($response->getHeaderLine('X-Content-Type-Options')) !== 'nosniff') {
            throw new UnsafeBodyException('A response with a body must be sent with X-Content-Type-Options: nosniff.');
        }

        if (self::active($response->getHeaderLine('Content-Type'))
            && !self::anyPolicyOwnScriptsOnly($response->getHeaderLine('Content-Security-Policy'))) {
            throw new UnsafeBodyException(
                'An HTML or XML response must be sent with a Content-Security-Policy that runs only its own scripts.',
            );
        }
    }

    /**
     * Goes back to the start of the body, when its stream can.
     */
    public function rewind(): void
    {
        if ($this->body->isSeekable()) {
            $this->body->rewind();
        }
    }

    public function eof(): bool
    {
        return $this->body->eof();
    }

    /**
     * The next bytes of the body, unchanged: they cannot run in a browser.
     *
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    public function read(int $length): string
    {
        return $this->body->read($length);
    }

    /**
     * Whether a browser could run the type, read up to the first space, tab, `;` or `(` as a browser reads it. Two
     * types joined by a comma, and any part of a `multipart/` body, are taken as such: a browser may render either.
     */
    private static function active(string $contentType): bool
    {
        $type = ltrim($contentType);
        $type = strtolower(substr($type, 0, strcspn($type, " \t;(")));

        return in_array($type, self::ACTIVE, true)
            || str_ends_with($type, '+xml')
            || str_starts_with($type, 'multipart/')
            || str_contains($contentType, ',');
    }

    /**
     * Whether one policy of the list, written as several headers or joined by commas, allows only the response's own
     * scripts: a browser enforces each of them.
     */
    private static function anyPolicyOwnScriptsOnly(string $policies): bool
    {
        return array_any(explode(',', $policies), self::ownScriptsOnly(...));
    }

    /**
     * Whether every script the policy allows, of an element or of an attribute, is the response's own.
     */
    private static function ownScriptsOnly(string $policy): bool
    {
        $directives = self::directives($policy);

        return array_all(self::SCRIPTS, static function (array $names) use ($directives): bool {
            $directive = array_find($names, static fn(string $name): bool => isset($directives[$name]));

            return $directive !== null && array_all(
                $directives[$directive],
                static fn(string $source): bool => preg_match(self::OWN_SCRIPT, $source) === 1,
            );
        });
    }

    /**
     * The directives of a policy, by lowercase name, each with its sources; the first of a name wins.
     *
     * @return array<string, list<string>>
     */
    private static function directives(string $policy): array
    {
        $directives = [];

        foreach (explode(';', $policy) as $directive) {
            $words = preg_split('/[\t\n\f\r ]+/', $directive, flags: PREG_SPLIT_NO_EMPTY);
            $words = $words === false ? [] : $words;
            $name = strtolower(array_shift($words) ?? '');
            $directives[$name] ??= $words;
        }

        return $directives;
    }
}
