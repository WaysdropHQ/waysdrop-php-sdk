<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

use Closure;

/**
 * Quote a bag, place an order, read orders. When the store cannot trade, `quote` and `create`
 * answer 403 `STORE_NOT_TRADING`; `get` and `list` still work.
 *
 * @phpstan-import-type StorefrontQuoteRequest from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontBagQuote from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontCreateOrderRequest from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontOrderPlaced from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontOrder from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type ListStorefrontOrdersParams from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontOrderListItem from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontPageInfo from \Waysdrop\Types\StorefrontTypes
 */
final class Orders
{
    /** @param Closure(string, string, string, array<string, mixed>, array<string, string>): mixed $send */
    public function __construct(private readonly Closure $send)
    {
    }

    /**
     * `POST .../quote`. With a `$shopperToken` (optional), offers the shopper qualifies for are included.
     *
     * @param StorefrontQuoteRequest $body
     * @return StorefrontBagQuote
     * @throws \InvalidArgumentException when `$shopperToken` is given and empty (nothing is sent)
     */
    public function quote(string $storeId, array $body, #[\SensitiveParameter] ?string $shopperToken = null): array
    {
        $headers = Request::shopperHeaders($shopperToken, false);
        /** @var StorefrontBagQuote */
        return ($this->send)('POST', Request::storePath($storeId, '/quote'), '', $body, $headers);
    }

    /**
     * `POST .../orders`. `$shopperToken` and `$idempotencyKey` are both required and checked
     * before any request. A total that changed since the quote is 409 `TOTAL_CHANGED`
     * (`$e->details['total']` is the new one).
     *
     * Save `checkoutId` and `paymentReference`. The shopper comes back to your `returnUrl` with
     * `?ref=<paymentReference>`; coming back is not proof of payment, so read the order. To sell
     * from a branch, order with the ids of its stock rows (`stock->list()`).
     *
     * @param StorefrontCreateOrderRequest $body
     * @return StorefrontOrderPlaced
     * @throws \InvalidArgumentException when the token is empty or the key is malformed (nothing is sent)
     */
    public function create(string $storeId, array $body, #[\SensitiveParameter] string $shopperToken, string $idempotencyKey): array
    {
        $headers = Request::shopperHeaders($shopperToken, true) + Request::keyHeaders($idempotencyKey);
        /** @var StorefrontOrderPlaced */
        return ($this->send)('POST', Request::storePath($storeId, '/orders'), '', $body, $headers);
    }

    /**
     * `GET .../orders`: the orders of this store and its branches placed with any of your
     * account's API keys, newest first. No shopper token, and nothing about the shopper.
     *
     * To catch up after your server was down, send `updatedSince` (the time of your last good
     * read, a minute earlier), keep it the same on every page and follow `page.nextCursor`. An
     * order can come twice: save by `orderId`. A `\DateTimeInterface` is sent as ISO 8601 UTC,
     * a string as given.
     *
     * @param ListStorefrontOrdersParams $params
     * @return array{items: list<StorefrontOrderListItem>, page: StorefrontPageInfo}
     * @throws \InvalidArgumentException for a key that is not in `$params`
     */
    public function list(string $storeId, array $params = []): array
    {
        $params = Request::only($params, ['updatedSince', 'limit', 'cursor']);
        $since = $params['updatedSince'] ?? null;
        $pairs = Request::pagePairs(array_intersect_key($params, ['limit' => 1, 'cursor' => 1]));
        $pairs[] = ['updatedSince', $since === null ? null : Request::isoUtc($since)];
        /** @var array{items: list<StorefrontOrderListItem>, page: StorefrontPageInfo} */
        return ($this->send)('GET', Request::storePath($storeId, '/orders'), Request::query($pairs), [], []);
    }

    /**
     * `GET .../orders/{orderId}`. `$shopperToken` is optional.
     *
     * @return StorefrontOrder
     * @throws \InvalidArgumentException when `$shopperToken` is given and empty (nothing is sent)
     */
    public function get(string $storeId, string $orderId, #[\SensitiveParameter] ?string $shopperToken = null): array
    {
        $headers = Request::shopperHeaders($shopperToken, false);
        /** @var StorefrontOrder */
        return ($this->send)('GET', Request::storePath($storeId, '/orders/' . Request::seg($orderId)), '', [], $headers);
    }
}
