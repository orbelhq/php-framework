<?php

declare(strict_types=1);

namespace Orbel\Observability;

/**
 * https://www.w3.org/TR/trace-context/
 *
 * @internal
 */
final readonly class TraceContext
{
    /** Version 00 stops after the flags. A later version can add parts, which are ignored. */
    private const string VERSION = '(?:00(?=.{53}\z)|(?!00|ff)[0-9a-f]{2})';

    private const string TRACE = '(?!0{32})([0-9a-f]{32})';

    private const string SPAN = '(?!0{16})[0-9a-f]{16}';

    private const string FLAGS = '[0-9a-f]{2}(?:\z|-)';

    private const string FORM = '/\A' . self::VERSION . '-' . self::TRACE . '-' . self::SPAN . '-' . self::FLAGS . '/';

    private function __construct(private string $id, private string $span) {}

    public static function from(string $traceparent): self
    {
        $isValid = preg_match(self::FORM, $traceparent, $part) === 1;

        return new self($isValid ? $part[1] : bin2hex(random_bytes(16)), bin2hex(random_bytes(8)));
    }

    /** The flag asks for no recording: only the server decides it. */
    public static function write(string $trace, string $span): string
    {
        return "00-{$trace}-{$span}-00";
    }

    /** @return array{trace_id: string, span_id: string} */
    public function fields(): array
    {
        return ['trace_id' => $this->id, 'span_id' => $this->span];
    }
}
