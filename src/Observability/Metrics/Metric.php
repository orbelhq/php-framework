<?php

declare(strict_types=1);

namespace Orbel\Observability\Metrics;

/**
 * The numbers that Prometheus reads, with the names, the labels and the buckets of the rules (O18).
 *
 * @internal
 */
enum Metric: string
{
    /** In seconds, as OpenTelemetry gives them for HTTP, then for a database. */
    private const array HTTP_BUCKETS = [0.005, 0.01, 0.025, 0.05, 0.075, 0.1, 0.25, 0.5, 0.75, 1, 2.5, 5, 7.5, 10];
    private const array DATABASE_BUCKETS = [0.001, 0.0025, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10];

    private const array HELP = [
        'http_server_request_duration_seconds' => 'How long each request took.',
        'http_server_step_duration_seconds_sum' => 'How long each step of the requests took, all together.',
        'http_server_step_duration_seconds_count' => 'How many times each step ran.',
        'http_client_request_duration_seconds' => 'How long each call to another service took.',
        'http_client_breaker_open' => '1 when a service does not work, and is not called any more.',
        'db_client_operation_duration_seconds' => 'How long each statement took.',
        'db_client_connection_count' => 'The connections to the database.',
        'db_client_connection_wait_time_seconds' => 'How long it took to get a connection to the database.',
        'events_total' => 'What happened in the business.',
        'events_pending' => 'The jobs that wait for the worker.',
        'events_oldest_pending_seconds' => 'How long the oldest job has waited.',
        'events_dead' => 'The jobs that are set aside, and wait for a person.',
        'events_blocked_seconds' => 'How long a job has waited behind one that failed.',
        'log_lines_total' => 'The lines of the logs.',
        'log_dropped_total' => 'The lines of the logs that are lost.',
        'process_resident_memory_bytes' => 'The memory that the program takes.',
        'process_cpu_seconds_total' => 'The processor time that the program took.',
    ];

    case RequestDuration = 'http_server_request_duration_seconds';
    case StepSeconds = 'http_server_step_duration_seconds_sum';
    case StepCount = 'http_server_step_duration_seconds_count';
    case CallDuration = 'http_client_request_duration_seconds';
    case BreakerOpen = 'http_client_breaker_open';
    case StatementDuration = 'db_client_operation_duration_seconds';
    case ConnectionCount = 'db_client_connection_count';
    case ConnectionWait = 'db_client_connection_wait_time_seconds';
    case Events = 'events_total';
    case JobsPending = 'events_pending';
    case OldestJobPending = 'events_oldest_pending_seconds';
    case JobsDead = 'events_dead';
    case JobsBlocked = 'events_blocked_seconds';
    case LogLines = 'log_lines_total';
    case LogDropped = 'log_dropped_total';
    case Memory = 'process_resident_memory_bytes';
    case ProcessorTime = 'process_cpu_seconds_total';

    /** @return list<string> */
    public function labels(): array
    {
        return match ($this) {
            self::RequestDuration => ['http_request_method', 'http_route', 'http_response_status_code'],
            self::StepSeconds, self::StepCount => ['http_route', 'step'],
            self::CallDuration => ['server_address', 'http_response_status_code'],
            self::BreakerOpen => ['server_address', 'server_port'],
            self::StatementDuration => ['db_system_name', 'db_operation_name'],
            self::ConnectionCount => ['db_client_connection_state'],
            self::Events => ['event'],
            self::LogLines, self::LogDropped => ['level'],
            default => [],
        };
    }

    public function help(): string
    {
        return self::HELP[$this->value];
    }

    /** @return non-empty-list<float> */
    public function buckets(): array
    {
        return match ($this) {
            self::RequestDuration, self::CallDuration => self::HTTP_BUCKETS,
            default => self::DATABASE_BUCKETS,
        };
    }
}
