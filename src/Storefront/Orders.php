<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

use Closure;

/**
 * Quote a bag, place an order, read an order. 403 `STORE_NOT_TRADING` when the store cannot trade.
 *
 * @phpstan-import-type StorefrontQuoteRequest from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontBagQuote from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontCreateOrderRequest from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontOrderPlaced from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontOrder from \Waysdrop\Types\StorefrontTypes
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
