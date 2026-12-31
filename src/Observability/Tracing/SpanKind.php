<?php

declare(strict_types=1);

namespace Orbel\Observability\Tracing;

/**
 * https://opentelemetry.io/docs/specs/otel/trace/api/#spankind, with the numbers of its protocol.
 *
 * @internal
 */
enum SpanKind: int
{
    case Internal = 1;
    case Server = 2;
    case Client = 3;
    case Consumer = 5;
}
