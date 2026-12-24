<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

use Closure;

/**
 * The Storefront API (`$client->storefront`, `/api/stores`, API 3.1.0): sell your own stores on
 * your own site. Secret key only. These routes never take the client's display currency: pass
 * `currency` where a call has it.
 *
 * A malformed idempotency key, and an empty shopper token where a route needs one, throw
 * `\InvalidArgumentException` before any request. Errors are `WaysdropException` with the code in
 * `apiCode()` (see `ErrorCodes::STOREFRONT`, and `ErrorCodes::COMMON` for what any call can
 * return), with `$nextStep`, `$correlationId` and, on `VALIDATION_FAILED`, `$errors`.
 */
final class Storefront
{
    public readonly Catalogue $catalogue;
    public readonly Stock $stock;
    public readonly Shoppers $shoppers;
    public readonly Orders $orders;
    public readonly Returns $returns;
    public readonly PriceOffers $priceOffers;

    /** @param Closure(string, string, string, array<string, mixed>|\stdClass, array<string, string>): mixed $send */
    public function __construct(Closure $send)
    {
        $this->catalogue = new Catalogue($send);
        $this->stock = new Stock($send);
        $this->shoppers = new Shoppers($send);
        $this->orders = new Orders($send);
        $this->returns = new Returns($send);
        $this->priceOffers = new PriceOffers($send);
    }
}
