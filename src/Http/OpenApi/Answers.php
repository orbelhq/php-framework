<?php

declare(strict_types=1);

namespace Orbel\Http\OpenApi;

use Orbel\Application\ActionMethod;
use Orbel\Routing\Route;
use Orbel\Security\Limits\Limit;
use Orbel\Security\Limits\SignInLimits;
use Orbel\Security\NextStep;
use Orbel\Validation\Schema\Schema;

/**
 * Describes what one address answers.
 *
 * @internal
 */
final readonly class Answers
{
    private const array NOTHING = ['description' => 'No Content'];

    private const array REFUSED = [
        'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]],
    ];

    public function __construct(private Service $service, private ViewSchemas $views) {}

    /** @return array<int|string, mixed> by status */
    public function of(Route $route, ActionMethod $call): array
    {
        return $this->successes($route, $call) + [
            '429' => [
                'description' => 'Too Many Requests: ' . implode(', ', $this->limits($route)),
                'headers' => ['Retry-After' => ['schema' => ['type' => 'integer']]],
            ] + self::REFUSED,
            'default' => ['description' => 'Refused'] + self::REFUSED,
        ];
    }

    /** @return array<int, mixed> by status */
    private function successes(Route $route, ActionMethod $call): array
    {
        return match (true) {
            $route->sendsFile => [$route->status => self::answer($route->status, ['*/*' => new Schema()], $route)],
            $call->views() === [] => [204 => self::NOTHING],
            default => $this->shown($route, $call),
        };
    }

    /** @return array<int, mixed> by status */
    private function shown(Route $route, ActionMethod $call): array
    {
        $views = $call->views();
        $usual = array_diff($views, [NextStep::class]);
        $answers = [];

        if ($usual !== []) {
            $schema = $this->oneOf($usual);
            $content = self::json($call->givesAPage() ? self::page($schema) : $schema);
            $answers[$route->status] = self::answer($route->status, $content, $route);
        }

        if ($call->canGiveNothing()) {
            $answers[204] = self::NOTHING;
        }

        if ($usual !== $views) {
            $answers[202] = [
                'description' => 'One more step before the session',
                'content' => self::json($this->views->of(NextStep::class)),
            ];
        }

        return $answers;
    }

    /** @param array<class-string> $views */
    private function oneOf(array $views): Schema
    {
        $schemas = array_map($this->views->of(...), array_values($views));

        return count($schemas) === 1 ? $schemas[0] : new Schema(['anyOf' => $schemas]);
    }

    private static function page(Schema $item): Schema
    {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'items' => ['type' => 'array', 'items' => $item],
                'nextCursor' => ['type' => ['string', 'null']],
            ],
            'required' => ['items', 'nextCursor'],
        ]);
    }

    /** @return array<string, mixed> */
    private static function json(Schema $schema): array
    {
        return ['application/json' => ['schema' => $schema]];
    }

    /**
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    private static function answer(int $status, array $content, Route $route): array
    {
        $headers = self::headers($route);

        return [
            'description' => self::sentence($status),
            ...($headers === [] ? [] : ['headers' => $headers]),
            'content' => $content,
        ];
    }

    private static function sentence(int $status): string
    {
        return match ($status) {
            201 => 'Created',
            202 => 'Accepted',
            default => 'OK',
        };
    }

    /** @return array<string, mixed> */
    private static function headers(Route $route): array
    {
        $names = [
            ...($route->status === 201 ? ['Location'] : []),
            ...($route->etag === null ? [] : ['ETag']),
        ];

        return array_fill_keys($names, ['schema' => ['type' => 'string']]);
    }

    /** @return list<string> */
    private function limits(Route $route): array
    {
        $signIns = $route->signInField === null
            ? []
            : new SignInLimits($this->service->signInsPerIp)->of($route->signInField);
        $limits = [Limit::perMinute($this->service->requestsPerMinute), ...$signIns, ...$route->limits];

        return array_map(static fn(Limit $limit): string => $limit->sentence(), $limits);
    }
}
