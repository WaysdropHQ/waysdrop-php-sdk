<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

use Closure;

/**
 * Stores, branches, products, offers, and product sync.
 *
 * A store that is suspended, inactive or switched off answers 403 `STORE_NOT_TRADING` on every
 * call here except `listStores()`.
 *
 * @phpstan-import-type StorefrontPageParams from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type ListStorefrontProductsParams from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type ListStorefrontOffersParams from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontProductSyncRequest from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontProductSyncResult from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontStore from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontBranch from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontProduct from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontOffer from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontPageInfo from \Waysdrop\Types\StorefrontTypes
 */
final class Catalogue
{
    /** @param Closure(string, string, string, array<string, mixed>, array<string, string>): mixed $send */
    public function __construct(private readonly Closure $send)
    {
    }

    /**
     * `GET /api/stores`: your account's stores. Stays open for a store that cannot trade.
     *
     * @param StorefrontPageParams $page
     * @return array{items: list<StorefrontStore>, page: StorefrontPageInfo}
     */
    public function listStores(array $page = []): array
    {
        /** @var array{items: list<StorefrontStore>, page: StorefrontPageInfo} */
        return ($this->send)('GET', 'api/stores', Request::query(Request::pagePairs($page)), [], []);
    }

    /**
     * `GET /api/stores/{storeId}`.
     *
     * @return StorefrontStore
     */
    public function getStore(string $storeId): array
    {
        /** @var StorefrontStore */
        return ($this->send)('GET', Request::storePath($storeId), '', [], []);
    }

    /**
     * `GET .../branches`.
     *
     * @param StorefrontPageParams $page
     * @return array{items: list<StorefrontBranch>, page: StorefrontPageInfo}
     */
    public function listBranches(string $storeId, array $page = []): array
    {
        $query = Request::query(Request::pagePairs($page));
        /** @var array{items: list<StorefrontBranch>, page: StorefrontPageInfo} */
        return ($this->send)('GET', Request::storePath($storeId, '/branches'), $query, [], []);
    }

    /**
     * `GET .../products`. `tags` repeat as `tag=key=value` (one per filter, in order), `ids` are
     * comma-joined (left out when empty), `updatedSince` is sent as ISO 8601 UTC with a `Z`.
     *
     * @param ListStorefrontProductsParams $params
     * @return array{items: list<StorefrontProduct>, page: StorefrontPageInfo}
     * @throws \InvalidArgumentException for a key that is not in `$params`
     */
    public function listProducts(string $storeId, array $params = []): array
    {
        $params = Request::only($params, ['limit', 'cursor', 'q', 'category', 'tags', 'ids', 'updatedSince', 'currency']);
        $pairs = Request::pagePairs(array_intersect_key($params, ['limit' => 1, 'cursor' => 1]));
        $pairs[] = ['q', Request::stringOrNull($params['q'] ?? null)];
        $pairs[] = ['category', Request::stringOrNull($params['category'] ?? null)];
        foreach ($params['tags'] ?? [] as $tag) {
            $pairs[] = ['tag', $tag['key'] . '=' . $tag['value']];
        }
        $ids = $params['ids'] ?? [];
        $pairs[] = ['ids', $ids === [] ? null : implode(',', $ids)];
        $since = $params['updatedSince'] ?? null;
        $pairs[] = ['updatedSince', $since === null ? null : Request::isoUtc($since)];
        $pairs[] = ['currency', Request::stringOrNull($params['currency'] ?? null)];
        /** @var array{items: list<StorefrontProduct>, page: StorefrontPageInfo} */
        return ($this->send)('GET', Request::storePath($storeId, '/products'), Request::query($pairs), [], []);
    }

    /**
     * `GET .../products/{idOrSlug}`. `$currency` is the display currency of the prices.
     *
     * @return StorefrontProduct
     */
    public function getProduct(string $storeId, string $idOrSlug, ?string $currency = null): array
    {
        $path = Request::storePath($storeId, '/products/' . Request::seg($idOrSlug));
        /** @var StorefrontProduct */
        return ($this->send)('GET', $path, Request::query([['currency', $currency]]), [], []);
    }

    /**
     * `GET .../offers`: offers checkout applies by itself and the store pays for (never Waysdrop-funded ones),
     * audiences `EVERYONE` and `PAST_BUYERS` only, so a page can be short.
     *
     * @param ListStorefrontOffersParams $params
     * @return array{items: list<StorefrontOffer>, page: StorefrontPageInfo}
     * @throws \InvalidArgumentException for a key that is not in `$params`
     */
    public function listOffers(string $storeId, array $params = []): array
    {
        $params = Request::only($params, ['limit', 'cursor', 'currency']);
        $pairs = Request::pagePairs(array_intersect_key($params, ['limit' => 1, 'cursor' => 1]));
        $pairs[] = ['currency', Request::stringOrNull($params['currency'] ?? null)];
        /** @var array{items: list<StorefrontOffer>, page: StorefrontPageInfo} */
        return ($this->send)('GET', Request::storePath($storeId, '/offers'), Request::query($pairs), [], []);
    }

    /**
     * `POST .../products/sync`: create and update products by SKU. `$idempotencyKey` is required
     * (`^[A-Za-z0-9_.:-]{1,255}$`, checked before any request). The answer is 200 even when
     * rows fail: read each row's `status`.
     *
     * @param StorefrontProductSyncRequest $body
     * @return StorefrontProductSyncResult
     * @throws \InvalidArgumentException when the idempotency key is malformed (nothing is sent)
     */
    public function syncProducts(string $storeId, array $body, string $idempotencyKey): array
    {
        $headers = Request::keyHeaders($idempotencyKey);
        /** @var StorefrontProductSyncResult */
        return ($this->send)('POST', Request::storePath($storeId, '/products/sync'), '', $body, $headers);
    }
}
