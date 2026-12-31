<?php

declare(strict_types=1);

namespace Orbel\Observability\Tracing;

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

    private const string SPAN = '(?!0{16})([0-9a-f]{16})';

    private const string FLAGS = '[0-9a-f]{2}(?:\z|-)';

    /** Only the server decides it, whatever its caller asks. */
    private const string NOT_RECORDED = '00';

    private const string RECORDED = '01';

    private const string FORM = '/\A' . self::VERSION . '-' . self::TRACE . '-' . self::SPAN . '-' . self::FLAGS . '/';

    /** @param string $parent the span that caused this one, empty when nothing did */
    private function __construct(
        public string $id,
        public string $span,
        public string $parent,
        private string $flags = self::NOT_RECORDED,
    ) {}

    public static function from(string $traceparent): self
    {
        $isValid = preg_match(self::FORM, $traceparent, $part) === 1;

        return new self($isValid ? $part[1] : bin2hex(random_bytes(16)), self::newSpan(), $isValid ? $part[2] : '');
    }

    /** For a part of the work that is sent too. */
    public function recordedChild(): self
    {
        return new self($this->id, self::newSpan(), $this->span, self::RECORDED);
    }

    public function under(self $parent): self
    {
        return clone($this, ['parent' => $parent->span]);
    }

    public function traceparent(): string
    {
        return "00-{$this->id}-{$this->span}-{$this->flags}";
    }

    private static function newSpan(): string
    {
        return bin2hex(random_bytes(8));
    }

    public static function write(string $trace, string $span): string
    {
        return new self($trace, $span, '')->traceparent();
    }

    /** @return array{trace_id: string, span_id: string} */
    public function fields(): array
    {
        return ['trace_id' => $this->id, 'span_id' => $this->span];
    }
}
