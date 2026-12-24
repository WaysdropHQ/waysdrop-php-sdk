<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

use Closure;

/**
 * An order's return: status, quote, booking. Every call needs the shopper token. Returns work
 * while the store cannot trade.
 *
 * @phpstan-import-type StorefrontReturn from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontReturnQuoteRequest from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontReturnQuote from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontReturnBookRequest from \Waysdrop\Types\StorefrontTypes
 */
final class Returns
{
    /** @param Closure(string, string, string, array<string, mixed>, array<string, string>): mixed $send */
    public function __construct(private readonly Closure $send)
    {
    }

    /**
     * `GET .../orders/{orderId}/return`.
     *
     * @return StorefrontReturn
     * @throws \InvalidArgumentException when `$shopperToken` is empty (nothing is sent)
     */
    public function get(string $storeId, string $orderId, #[\SensitiveParameter] string $shopperToken): array
    {
        $headers = Request::shopperHeaders($shopperToken, true);
        /** @var StorefrontReturn */
        return ($this->send)('GET', $this->path($storeId, $orderId), '', [], $headers);
    }

    /**
     * `POST .../orders/{orderId}/return/quote`.
     *
     * @param StorefrontReturnQuoteRequest $body
     * @return StorefrontReturnQuote
     * @throws \InvalidArgumentException when `$shopperToken` is empty (nothing is sent)
     */
    public function quote(string $storeId, string $orderId, array $body, #[\SensitiveParameter] string $shopperToken): array
    {
        $headers = Request::shopperHeaders($shopperToken, true);
        /** @var StorefrontReturnQuote */
        return ($this->send)('POST', $this->path($storeId, $orderId) . '/quote', '', $body, $headers);
    }

    /**
     * `POST .../orders/{orderId}/return`. `$shopperToken` and `$idempotencyKey` are both required
     * and checked before any request.
     *
     * @param StorefrontReturnBookRequest $body
     * @return StorefrontReturn
     * @throws \InvalidArgumentException when the token is empty or the key is malformed (nothing is sent)
     */
    public function book(string $storeId, string $orderId, array $body, #[\SensitiveParameter] string $shopperToken, string $idempotencyKey): array
    {
        $headers = Request::shopperHeaders($shopperToken, true) + Request::keyHeaders($idempotencyKey);
        /** @var StorefrontReturn */
        return ($this->send)('POST', $this->path($storeId, $orderId), '', $body, $headers);
    }

    private function path(string $storeId, string $orderId): string
    {
        return Request::storePath($storeId, '/orders/' . Request::seg($orderId) . '/return');
    }
}
