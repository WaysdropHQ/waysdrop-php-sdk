<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

use Closure;

/**
 * A branch's stock, read and set row by row. 403 `STORE_NOT_TRADING` when the store cannot trade.
 *
 * @phpstan-import-type StorefrontPageParams from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontBranchStock from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontStockRow from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontStockPushResult from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontPageInfo from \Waysdrop\Types\StorefrontTypes
 */
final class Stock
{
    /** @param Closure(string, string, string, array<string, mixed>, array<string, string>): mixed $send */
    public function __construct(private readonly Closure $send)
    {
    }

    /**
     * `GET .../branches/{branchId}/stock`. Pass the store's own id as `$branchId` for the main store.
     * To sell from a branch, quote and order with a row's `branchVariantId`, or its
     * `branchProductId` when that is null. The store's own ids sell from the main store.
     *
     * @param StorefrontPageParams $page
     * @return array{items: list<StorefrontBranchStock>, page: StorefrontPageInfo}
     */
    public function list(string $storeId, string $branchId, array $page = []): array
    {
        $path = Request::storePath($storeId, '/branches/' . Request::seg($branchId) . '/stock');
        /** @var array{items: list<StorefrontBranchStock>, page: StorefrontPageInfo} */
        return ($this->send)('GET', $path, Request::query(Request::pagePairs($page)), [], []);
    }

    /**
     * `PUT .../branches/{branchId}/stock` with `{"items": $rows}` (at most 500 rows). Each row
     * names exactly one of `sku`, `variantId` and `productId` (the server answers
     * `ONE_IDENTIFIER` otherwise). `$idempotencyKey` is required and checked before any request.
     * The answer is 200 even when rows fail: read each row's `status`.
     *
     * @param list<StorefrontStockRow> $rows
     * @return StorefrontStockPushResult
     * @throws \InvalidArgumentException when the idempotency key is malformed (nothing is sent)
     */
    public function set(string $storeId, string $branchId, array $rows, string $idempotencyKey): array
    {
        $headers = Request::keyHeaders($idempotencyKey);
        $path = Request::storePath($storeId, '/branches/' . Request::seg($branchId) . '/stock');
        /** @var StorefrontStockPushResult */
        return ($this->send)('PUT', $path, '', ['items' => $rows], $headers);
    }
}
