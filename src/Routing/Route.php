<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Action\Paging;

final class Route
{
    private const array BYTES = ['KB' => 1 << 10, 'MB' => 1 << 20];

    private const array SECONDS = ['second' => 1, 'minute' => 60];

    /** @internal */
    public private(set) bool $isPublic = false;

    /** @internal */
    public private(set) int $maxBytes = 1 << 20;

    /** @internal */
    public private(set) int $timeoutSeconds = 30;

    /** @internal */
    public private(set) int $maxItems = Paging::MAX;

    /** @internal */
    public private(set) ?Feature $feature = null;

    /** @internal */
    public private(set) ?string $etag = null;

    /**
     * @internal
     * @var array<string, string> the names, by field
     */
    public private(set) array $headers = [];

    /** @param class-string $action */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $action,
        public readonly string $actionMethod,
        public readonly int $status,
    ) {
        RouteCollector::add($this);
    }

    /** @param class-string $action */
    public static function get(string $path, string $action, string $actionMethod = 'run'): self
    {
        return new self('GET', $path, $action, $actionMethod, 200);
    }

    /** @param class-string $action */
    public static function post(string $path, string $action, int $status = 200): self
    {
        if (!in_array($status, [200, 201, 204], true)) {
            throw new LogicException("{$path}: a POST succeeds with 200, 201 when it creates, or 204 (H13).");
        }

        return new self('POST', $path, $action, 'run', $status);
    }

    /** @param class-string $action */
    public static function patch(string $path, string $action): self
    {
        return new self('PATCH', $path, $action, 'run', 200);
    }

    /** @param class-string $action */
    public static function delete(string $path, string $action): self
    {
        return new self('DELETE', $path, $action, 'run', 200);
    }

    /**
     * A phone number or a name must not be written in an address, so this read is a POST on `/search`.
     *
     * @param class-string $action
     */
    public static function search(string $path, string $action, string $actionMethod): self
    {
        return new self('POST', "{$path}/search", $action, $actionMethod, 200);
    }

    public function public(): self
    {
        $this->isPublic = true;

        return $this;
    }

    /** @param ?class-string $otherwise */
    public function feature(string $name, ?string $otherwise = null): self
    {
        $this->feature = new Feature($name, $otherwise);

        return $this;
    }

    /** `->etag('version')`: the header `ETag` repeats this field of the view. */
    public function etag(string $field): self
    {
        $this->etag = $field;

        return $this;
    }

    /** `->header('X-Shop', 'shop')`: this field of the input comes from the header. */
    public function header(string $name, string $field): self
    {
        $this->headers[$field] = $name;

        return $this;
    }

    public function maxPageSize(int $items): self
    {
        if ($items < 1 || $items > 1_000) {
            throw new LogicException("{$this->path}: maxPageSize() accepts 1 to 1000 items (P22).");
        }

        $this->maxItems = $items;

        return $this;
    }

    /** `->maxBody('5 MB')`: 50 MB at most. */
    public function maxBody(string $size): self
    {
        $isRead = preg_match('/\A([1-9]\d{0,4}) (KB|MB)\z/', $size, $part) === 1;
        $bytes = $isRead ? (int) $part[1] * self::BYTES[$part[2]] : 0;

        if ($bytes === 0 || $bytes > 50 * self::BYTES['MB']) {
            throw new LogicException("{$this->path}: write maxBody() as '5 MB' or '500 KB', 50 MB at most (P22).");
        }

        $this->maxBytes = $bytes;

        return $this;
    }

    /** `->timeout('2 minutes')`: 5 minutes at most. */
    public function timeout(string $duration): self
    {
        $isRead = preg_match('/\A([1-9]\d{0,2}) (second|minute)s?\z/', $duration, $part) === 1;
        $seconds = $isRead ? (int) $part[1] * self::SECONDS[$part[2]] : 0;

        if ($seconds === 0 || $seconds > 5 * self::SECONDS['minute']) {
            throw new LogicException(
                "{$this->path}: write timeout() as '40 seconds' or '2 minutes', 5 minutes at most (P22).",
            );
        }

        $this->timeoutSeconds = $seconds;

        return $this;
    }
}
