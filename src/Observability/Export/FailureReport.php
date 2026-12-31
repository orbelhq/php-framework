<?php

declare(strict_types=1);

namespace Orbel\Observability\Export;

use Orbel\Observability\Logging\ExceptionFields;
use Orbel\Observability\Logging\FatalErrorFields;
use Orbel\Observability\Logging\JsonLine;
use Throwable;

/**
 * A failure as Sentry reads it, with the texts of the logs: nothing of a caller, and nothing of the machine (O24).
 *
 * https://develop.sentry.dev/sdk/foundations/envelopes/event-payloads/
 *
 * @internal
 *
 * @phpstan-type Frame array<string, bool|int|string>
 */
final readonly class FailureReport
{
    /** Those next to the failure: a function that calls itself can give thousands of them. */
    private const int MOST_FRAMES = 100;

    private const int JSON = JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES;

    /** @param list<Frame> $frames the oldest first */
    private function __construct(private string $type, private string $message, private array $frames) {}

    public static function of(Throwable $error): self
    {
        return new self($error::class, ExceptionFields::of($error)['exception.message'], self::frames($error));
    }

    /** @param ?array{type: int, message: string, file: string, line: int, ...} $last what `error_get_last` gives */
    public static function ofAFatalError(?array $last): self
    {
        $fields = FatalErrorFields::of($last);
        $frames = $last === null ? [] : [self::frame($last['file'], $last['line'], '')];

        return new self(
            $fields['exception.type'],
            JsonLine::cut($fields['exception.message'], JsonLine::MAX_VALUE),
            $frames,
        );
    }

    /** @param array<string, mixed> $context what each line of the logs says about the request, or the job */
    public function text(ServiceResource $service, array $context): string
    {
        $trace = array_intersect_key($context, ['trace_id' => true, 'span_id' => true]);
        $tags = array_filter(array_diff_key($context, $trace), is_scalar(...));
        $stack = $this->frames === [] ? [] : ['stacktrace' => ['frames' => $this->frames]];

        return json_encode([
            'timestamp' => microtime(true),
            'platform' => 'php',
            'level' => 'error',
            'release' => "{$service->name}@{$service->version}",
            'environment' => $service->environment,
            'exception' => ['values' => [[
                'type' => self::readable($this->type),
                'value' => self::readable($this->message),
                ...$stack,
            ]]],
            'tags' => array_map(strval(...), $tags),
        ] + ($trace === [] ? [] : ['contexts' => ['trace' => $trace]]), self::JSON);
    }

    /**
     * PHP says where a function was called, and Sentry wants the function that holds this line: it is the next call.
     *
     * @return list<Frame>
     */
    private static function frames(Throwable $error): array
    {
        $calls = array_slice($error->getTrace(), 0, self::MOST_FRAMES);
        $places = [['file' => $error->getFile(), 'line' => $error->getLine()], ...$calls];
        $frames = [];

        foreach ($places as $position => $place) {
            $call = $calls[$position] ?? ['function' => ''];
            $function = ($call['class'] ?? '') . ($call['type'] ?? '') . $call['function'];
            $frames[] = self::frame($place['file'] ?? 'php', $place['line'] ?? 0, $function);
        }

        return array_reverse($frames);
    }

    /** @return Frame */
    private static function frame(string $file, int $line, string $function): array
    {
        return [
            'filename' => $file,
            'lineno' => $line,
            'function' => self::readable($function),
            'in_app' => !str_contains($file, '/vendor/'),
        ];
    }

    /** PHP writes a zero byte in the name of a class without a name, and PostgreSQL refuses it behind Sentry. */
    private static function readable(string $text): string
    {
        return str_replace("\0", ' ', $text);
    }
}
