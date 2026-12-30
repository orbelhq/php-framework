<?php

declare(strict_types=1);

namespace Orbel\Cache;

use JsonException;
use Orbel\Application\Json;
use Orbel\Application\Page;
use Orbel\Application\UnreadableView;
use Orbel\Application\View;
use Orbel\Application\ViewReader;
use stdClass;

/**
 * Writes the views that a query gave, and makes them again.
 *
 * @internal
 * @template T of View
 */
final readonly class ViewText
{
    /** @param class-string<T> $view */
    public function __construct(private string $view) {}

    /** @throws UnreadableView when this is not a view of this class, a list or a page of them */
    public function write(mixed $shown): string
    {
        $views = match (true) {
            $shown instanceof Page => $shown->items,
            is_array($shown) => $shown,
            default => [$shown],
        };

        foreach ($views as $view) {
            if (get_debug_type($view) !== $this->view) {
                throw new UnreadableView('The query gave ' . get_debug_type($view) . '.');
            }
        }

        return Json::write((object) ['class' => $this->view, 'shown' => $shown]);
    }

    /**
     * @return T
     * @throws UnreadableView when another query, another version of the project or another program wrote it
     */
    public function one(string $text): View
    {
        return ViewReader::read($this->view, $this->shownIn($text));
    }

    /**
     * @return list<T>
     * @throws UnreadableView
     */
    public function list(string $text): array
    {
        return $this->views($this->shownIn($text));
    }

    /**
     * @return Page<T>
     * @throws UnreadableView
     */
    public function page(string $text): Page
    {
        $page = $this->shownIn($text);

        if (!$page instanceof stdClass) {
            throw new UnreadableView('This is not a page.');
        }

        $cursor = $page->nextCursor ?? null;

        return new Page($this->views($page->items ?? null), is_string($cursor) ? $cursor : null);
    }

    private function shownIn(string $text): mixed
    {
        try {
            $kept = json_decode($text, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new UnreadableView('This is not JSON.', previous: $error);
        }

        return $kept instanceof stdClass && ($kept->class ?? '') === $this->view
            ? $kept->shown ?? null
            : throw new UnreadableView("This is not a {$this->view}.");
    }

    /** @return list<T> */
    private function views(mixed $items): array
    {
        return is_array($items)
            ? array_map(fn(mixed $one): View => ViewReader::read($this->view, $one), array_values($items))
            : throw new UnreadableView('This is not a list.');
    }
}
