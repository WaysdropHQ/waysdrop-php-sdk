<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

use Closure;

/**
 * Prices a shopper offers your store ("offers" elsewhere are promotions). Your store answers in
 * Waysdrop, not here. Every call needs a shopper token; those that change something also need an
 * idempotency key and a phone sign-in. An empty token or a malformed key throws
 * `\InvalidArgumentException` and nothing is sent. Reading offers works while the store cannot
 * trade.
 *
 * @phpstan-import-type StorefrontPriceOffer from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontPriceOfferBounds from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontPriceOfferItem from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontMakePriceOfferRequest from \Waysdrop\Types\StorefrontTypes
 */
final class PriceOffers
{
    /** @param Closure(string, string, string, array<string, mixed>|\stdClass, array<string, string>): mixed $send */
    public function __construct(private readonly Closure $send)
    {
    }

    /**
     * `GET .../price-offers/bounds`: the prices the shopper may offer for an item.
     *
     * @param StorefrontPriceOfferItem $item
     * @return StorefrontPriceOfferBounds
     */
    public function bounds(string $storeId, array $item, #[\SensitiveParameter] string $shopperToken): array
    {
        $query = Request::query([
            ['variantId', $item['variantId'] ?? null],
            ['productId', $item['productId'] ?? null],
            ['quantity', $item['quantity']],
        ]);
        /** @var StorefrontPriceOfferBounds */
        return $this->read($storeId, '/bounds', $query, $shopperToken);
    }

    /**
     * `POST .../price-offers`: offer the store a price. It can come back already answered.
     *
     * @param StorefrontMakePriceOfferRequest $body
     * @return StorefrontPriceOffer
     */
    public function make(string $storeId, array $body, #[\SensitiveParameter] string $shopperToken, string $idempotencyKey): array
    {
        return $this->write($storeId, '', $body, $shopperToken, $idempotencyKey);
    }

    /**
     * `GET .../price-offers`: the shopper's price offers at this store, newest first.
     *
     * @param array{limit?: int, cursor?: string} $page
     * @return array{items: list<StorefrontPriceOffer>, page: array{limit: int, nextCursor: string|null}}
     */
    public function list(string $storeId, #[\SensitiveParameter] string $shopperToken, array $page = []): array
    {
        /** @var array{items: list<StorefrontPriceOffer>, page: array{limit: int, nextCursor: string|null}} */
        return $this->read($storeId, '', Request::query(Request::pagePairs($page)), $shopperToken);
    }

    /**
     * `GET .../price-offers/{offerId}`.
     *
     * @return StorefrontPriceOffer
     */
    public function get(string $storeId, string $offerId, #[\SensitiveParameter] string $shopperToken): array
    {
        /** @var StorefrontPriceOffer */
        return $this->read($storeId, '/' . Request::seg($offerId), '', $shopperToken);
    }

    /**
     * Agree to the store's price.
     *
     * @return StorefrontPriceOffer
     */
    public function accept(string $storeId, string $offerId, #[\SensitiveParameter] string $shopperToken, string $idempotencyKey): array
    {
        return $this->write($storeId, '/' . Request::seg($offerId) . '/accept', [], $shopperToken, $idempotencyKey);
    }

    /**
     * Answer the store with another price for one, within `counterRange`.
     *
     * @return StorefrontPriceOffer
     */
    public function counter(string $storeId, string $offerId, string $unitPriceMinor, #[\SensitiveParameter] string $shopperToken, string $idempotencyKey): array
    {
        return $this->write($storeId, '/' . Request::seg($offerId) . '/counter', ['unitPriceMinor' => $unitPriceMinor], $shopperToken, $idempotencyKey);
    }

    /**
     * End the offer. A `$note` (at most 200 characters) needs a `$reason`.
     *
     * @param 'PRICE_TOO_HIGH'|'OTHER'|null $reason
     * @return StorefrontPriceOffer
     */
    public function decline(string $storeId, string $offerId, #[\SensitiveParameter] string $shopperToken, string $idempotencyKey, ?string $reason = null, ?string $note = null): array
    {
        $body = array_filter(['reason' => $reason, 'note' => $note], static fn (?string $v): bool => $v !== null);
        // The server needs a JSON object here even with neither field: an empty PHP array would send no body.
        return $this->write($storeId, '/' . Request::seg($offerId) . '/decline', $body === [] ? new \stdClass() : $body, $shopperToken, $idempotencyKey);
    }

    /**
     * Take the offer back, or give up an agreed price no order holds.
     *
     * @return StorefrontPriceOffer
     */
    public function withdraw(string $storeId, string $offerId, #[\SensitiveParameter] string $shopperToken, string $idempotencyKey): array
    {
        return $this->write($storeId, '/' . Request::seg($offerId) . '/withdraw', [], $shopperToken, $idempotencyKey);
    }

    private function read(string $storeId, string $rest, string $query, #[\SensitiveParameter] string $shopperToken): mixed
    {
        $headers = Request::shopperHeaders($shopperToken, true);
        return ($this->send)('GET', Request::storePath($storeId, '/price-offers' . $rest), $query, [], $headers);
    }

    /**
     * @param array<string, mixed>|\stdClass $body
     * @return StorefrontPriceOffer
     */
    private function write(string $storeId, string $rest, array|\stdClass $body, #[\SensitiveParameter] string $shopperToken, string $idempotencyKey): array
    {
        $headers = Request::shopperHeaders($shopperToken, true) + Request::keyHeaders($idempotencyKey);
        /** @var StorefrontPriceOffer */
        return ($this->send)('POST', Request::storePath($storeId, '/price-offers' . $rest), '', $body, $headers);
    }
}
