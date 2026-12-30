<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use LogicException;
use Orbel\Application\Page;
use Orbel\Application\UnreadableView;
use Orbel\Application\View;

/** Gives what the query reads, or what the cache still keeps of it. */
final readonly class RememberedQuery
{
    /**
     * @internal
     * @param Closure(): mixed $query
     * @param ?Entry $entry null when nothing can be kept now
     */
    public function __construct(private Closure $query, private ?Entry $entry) {}

    /**
     * @template T of View
     * @param class-string<T> $view
     * @return T
     */
    public function get(string $view): View
    {
        $text = new ViewText($view);

        return $this->shown($text, $text->one(...));
    }

    /**
     * @template T of View
     * @param class-string<T> $view
     * @return list<T>
     */
    public function list(string $view): array
    {
        $text = new ViewText($view);

        return $this->shown($text, $text->list(...));
    }

    /**
     * @template T of View
     * @param class-string<T> $view
     * @return Page<T>
     */
    public function page(string $view): Page
    {
        $text = new ViewText($view);

        return $this->shown($text, $text->page(...));
    }

    /**
     * @template T of View
     * @template S of Page<T>|T|list<T>
     * @param ViewText<T> $text
     * @param Closure(string): S $read
     * @return S
     */
    private function shown(ViewText $text, Closure $read): array|Page|View
    {
        $fresh = fn(): string => $this->fresh($text, $read);

        return $this->entry === null ? $read($fresh()) : $this->entry->shown($read, $fresh);
    }

    /**
     * What cannot be read again is refused now, not at the next request.
     *
     * @template T of View
     * @param ViewText<T> $text
     * @param Closure(string): mixed $read
     */
    private function fresh(ViewText $text, Closure $read): string
    {
        $shown = ($this->query)();

        try {
            $written = $text->write($shown);
            $read($written);
        } catch (UnreadableView $error) {
            throw new LogicException(
                'The cache cannot keep what this query gives. Name its view in get(), list() or page(). '
                . "{$error->getMessage()} (R4)",
                previous: $error,
            );
        }

        return $written;
    }
}
