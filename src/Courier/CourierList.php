<?php

declare(strict_types=1);

namespace Waysdrop\Courier;

/**
 * What a list method returns. Nothing is sent until you use it, in one of two ways:
 *
 * ```php
 * foreach ($courier->listJobs() as $job) {}      // every item, page after page
 * ['items' => $items, 'page' => $page] = $courier->listJobs()->page(); // one page
 * ```
 *
 * Each use asks again. A call that fails throws `CourierError`, on any page.
 *
 * @template T
 *
 * @implements \IteratorAggregate<int, T>
 *
 * @phpstan-import-type PageInfo from CourierTypes
 */
final class CourierList implements \IteratorAggregate
{
    /**
     * @internal
     *
     * @param \Closure(string|null): array{items: list<T>, page: PageInfo} $load one page, after this cursor
     */
    public function __construct(private readonly \Closure $load)
    {
    }

    /**
     * One page: the first one, or the one after the `cursor` in your filters.
     * `page.nextCursor` is null on the last page.
     *
     * @return array{items: list<T>, page: PageInfo}
     */
    public function page(): array
    {
        return ($this->load)(null);
    }

    /**
     * Every item. The next page is fetched when you get there.
     *
     * @return \Generator<int, T>
     */
    public function getIterator(): \Generator
    {
        $cursor = null;
        do {
            $page = ($this->load)($cursor);
            // Not `yield from`: its keys would start again on every page.
            foreach ($page['items'] as $item) {
                yield $item;
            }
            $cursor = $page['page']['nextCursor'];
        } while ($cursor !== null && $cursor !== '');
    }
}
