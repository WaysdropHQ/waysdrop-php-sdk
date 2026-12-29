<?php

declare(strict_types=1);

namespace Waysdrop;

/**
 * `details.code` values by route family, each with its HTTP status. The API adds codes over
 * time: match on these, and fall back on `WaysdropException::$statusCode` for any other. A code
 * with a second status says so, so always read the status from the error.
 */
final class ErrorCodes
{
    /**
     * What any `/api/*` call can return: the request can't be read, the key is refused, a limit
     * is reached, or Waysdrop is busy. `$e->nextStep` says what to do about a refused key, a
     * limit, `MAINTENANCE` and `SERVICE_BUSY`. On `$client->webhooks` a refused key has the
     * general code `UNAUTHENTICATED` or `FORBIDDEN` instead, with these codes in `$e->reason()`:
     * see `WEBHOOK`.
     */
    public const COMMON = [
        // A field is wrong: see `$e->errors`.
        'VALIDATION_FAILED' => 400,
        'API_KEY_MISSING' => 401,
        'API_KEY_WRONG_HEADER' => 401,
        'API_KEY_MALFORMED' => 401,
        'API_KEY_WRONG_TYPE' => 401,
        'API_KEY_INVALID' => 401,
        'API_KEY_WRONG_ENVIRONMENT' => 401,
        'API_KEY_IP_NOT_ALLOWED' => 401,
        'API_BILLING_UNPAID' => 402,
        'API_KEY_INACTIVE' => 403,
        'API_KEY_EXPIRED' => 403,
        // Waysdrop suspended a store of this account: contact support. The same key works again
        // afterwards.
        'API_KEY_STORE_SUSPENDED' => 403,
        'API_KEY_ORIGIN_NOT_ALLOWED' => 403,
        // 401 on a route that takes no public key at all.
        'API_KEY_PUBLIC_NOT_ALLOWED' => 403,
        'API_KEY_ROUTE_NOT_ALLOWED' => 403,
        'SECRET_KEY_IN_BROWSER' => 403,
        // JSON over 5 MB. Sending it again does not help.
        'PAYLOAD_TOO_LARGE' => 413,
        // A character set or encoding the API doesn't take. Sending it again does not help.
        'UNSUPPORTED_MEDIA_TYPE' => 415,
        'QUOTA_EXCEEDED' => 429,
        'RATE_LIMITED' => 429,
        // Maintenance, or read-only for calls that change something. Nothing was done: send it
        // again after `$e->retryAfterSeconds`, with the same idempotency key.
        'MAINTENANCE' => 503,
        // The problem is on Waysdrop's side. Keep the API key and the shopper token, and try again.
        'SERVICE_BUSY' => 503,
    ];

    /** Codes only `Client::createDeliveryRequest()` returns. */
    public const DELIVERY_REQUEST = [
        'PAYMENT_METHOD_NOT_SUPPORTED' => 422,
        'DELIVERY_TYPE_NOT_SUPPORTED' => 422,
    ];

    /** The codes of `Client::createPaymentCheckout()`. */
    public const PAYMENT = [
        // No payment page for this amount or country. Nothing was charged.
        'PAYMENT_UNAVAILABLE' => 422,
        // Too much for one payment: `$e->details['maximum']['charge']` is the most the payer can
        // pay now. `maximum` has `usd`, `credit` and `charge`, each `['minor' => text, 'currency' => ...]`.
        'TOP_UP_OVER_MAXIMUM' => 422,
    ];

    /** The codes of `Client::cancelDeliveryRequest()`. */
    public const CANCEL_DELIVERY = [
        // The courier has collected it, or it has ended.
        'DELIVERY_NOT_CANCELLABLE' => 409,
    ];

    /**
     * `$e->apiCode()` values of `$client->webhooks`. The general ones come first. For a refused
     * key or a limit `$e->reason()` says exactly what is wrong, with a code of `COMMON` such as
     * `API_KEY_EXPIRED`.
     */
    public const WEBHOOK = [
        // An id is not a UUID, or the body can't be read.
        'BAD_REQUEST' => 400,
        'INVALID_CURSOR' => 400,
        // A field is wrong: see `$e->errors`.
        'VALIDATION_FAILED' => 400,
        // The key is missing, wrong or a public one: see `$e->reason()`.
        'UNAUTHENTICATED' => 401,
        // Unpaid API usage: top up your merchant wallet.
        'HTTP_402' => 402,
        // The key can't be used now: see `$e->reason()`.
        'FORBIDDEN' => 403,
        'RATE_LIMITED' => 429,
        'INTERNAL_ERROR' => 500,
        'SERVICE_UNAVAILABLE' => 503,
        'WEBHOOK_DELIVERY_NOT_FOUND' => 404,
        'WEBHOOK_ENDPOINT_NOT_FOUND' => 404,
        // It is being sent right now: look at it again in a moment.
        'WEBHOOK_DELIVERY_IN_FLIGHT' => 409,
        // Switch the endpoint on first: `updateEndpoint($id, ['status' => 'enabled'])`.
        'WEBHOOK_ENDPOINT_DISABLED' => 409,
        // You have `$e->details['max']` endpoints: delete one first.
        'WEBHOOK_ENDPOINT_LIMIT' => 409,
        // Only an endpoint that is `legacy` already can be sent `'format' => 'legacy'`.
        'WEBHOOK_FORMAT_LEGACY_ONLY' => 409,
        // A `legacy` endpoint is always sent every event. Move it to `v2` to choose.
        'WEBHOOK_LEGACY_EVENTS_FIXED' => 409,
        // `$e->details['types']` names the ones Waysdrop doesn't know.
        'WEBHOOK_EVENT_TYPE_UNKNOWN' => 422,
        // `from` must be before `to`, at most 7 days before it and 28 days ago.
        'WEBHOOK_REPLAY_RANGE_INVALID' => 422,
        // Waysdrop can't send to this address: `$e->reason()` says why, such as `NOT_HTTPS`.
        'WEBHOOK_URL_INVALID' => 422,
        // 5 pings a minute per endpoint.
        'WEBHOOK_PING_RATE_LIMITED' => 429,
    ];

    /** The codes of `Client::resendCollectionLink()`. */
    public const COLLECTION_LINK = [
        'DELIVERY_NOT_FOUND' => 404,
        // No courier yet: the link is sent by itself once one takes the delivery.
        'COLLECTION_NOT_READY' => 409,
        // `details.reason`: FINISHED, NO_LINK_USED or NO_CONTACT.
        'COLLECTION_LINK_NOT_NEEDED' => 409,
        // 1 a minute and 5 a day per pickup: wait `retryAfterSeconds` of the exception.
        'COLLECTION_LINK_LIMIT' => 429,
    ];

    /**
     * The Storefront routes (`$client->storefront`, API 3.1.0); what any call can return is in
     * `COMMON`. A code shared with `WaysdropException::MULTI_STOP_ERROR_STATUS` has the same status
     * in both, except `PRICING_UNAVAILABLE`. Row results of a stock push or a product sync are not
     * errors: read each row's `status`.
     *
     * `STORE_NOT_TRADING` (a store that is suspended, inactive or switched off) does not stop
     * `listStores`, `shoppers->me`, `shoppers->signOut`, `orders->get`, `orders->list`, returns,
     * or reading price offers.
     */
    public const STOREFRONT = [
        'CONTACT_REQUIRED' => 400,
        'IDEMPOTENCY_KEY_INVALID' => 400,
        'IDEMPOTENCY_KEY_REQUIRED' => 400,
        'INVALID_CURSOR' => 400,
        // Choose another date or slot. 409 on an order whose slot ends before the store opens.
        'INVALID_DELIVERY_SLOT' => 400,
        // The variant or the add-ons are not right for the product.
        'INVALID_OPTIONS' => 400,
        'LOGIN_CODE_INVALID' => 400,
        // Take the code (`details.promoCode`) out. 409 when it stopped working while the order was placed.
        'PROMO_INVALID' => 400,
        'STOPS_INVALID_INPUT' => 400,
        'SHOPPER_TOKEN_INVALID' => 401,
        'INSUFFICIENT_FUNDS' => 402,
        // The next four: Waysdrop refuses this account a sign-in on your site. Don't send another code.
        'ACCOUNT_BANNED' => 403,
        // `details.restorableUntil` when the account can still be brought back.
        'ACCOUNT_CLOSED' => 403,
        'ACCOUNT_UNAVAILABLE' => 403,
        'IDENTITY_BLOCKED' => 403,
        'PASSWORD_LOGIN_REQUIRED' => 403,
        'PHONE_REQUIRED' => 403,
        'STORE_NOT_TRADING' => 403,
        'BRANCH_NOT_FOUND' => 404,
        'ORDER_NOT_FOUND' => 404,
        'PRICE_OFFER_NOT_FOUND' => 404,
        'PRODUCT_NOT_FOUND' => 404,
        'QUOTE_NOT_FOUND' => 404,
        'STORE_NOT_FOUND' => 404,
        // A flash deal in the bag has ended, is over the shopper's limit, or has sold out: quote again.
        'FLASH_ENDED' => 409,
        'FLASH_LIMIT_REACHED' => 409,
        'FLASH_SOLD_OUT' => 409,
        'IDEMPOTENCY_KEY_REUSED' => 409,
        'IDEMPOTENCY_REQUEST_IN_PROGRESS' => 409,
        'IDEMPOTENCY_RESPONSE_UNAVAILABLE' => 409,
        // `details.stores` names the short lines and what is left:
        // [{storeId, lines: [{productId, variantId, requested, available}]}].
        'INSUFFICIENT_STOCK' => 409,
        // The shopper owns or works for this store.
        'OWN_STORE_PURCHASE' => 409,
        'PRICE_OFFER_CHANGED' => 409,
        'PRICE_OFFER_IN_USE' => 409,
        'PRICE_OFFER_UNAVAILABLE' => 409,
        // An item or variant is not on sale, or has no price, now: quote again without it.
        'PRODUCT_UNAVAILABLE' => 409,
        // Two of the codes can't be used together.
        'PROMO_CONFLICT' => 409,
        'RETURN_FEE_DUE' => 409,
        'RETURN_IN_APP' => 409,
        'RETURN_NOT_ELIGIBLE' => 409,
        'RETURN_TERMS_CHANGED' => 409,
        // The seller takes no orders now: quote again later.
        'STORE_UNAVAILABLE' => 409,
        'TOTAL_CHANGED' => 409,
        // A failed order retried after more than 2 hours: quote again and use a new idempotency key.
        'CHECKOUT_SESSION_EXPIRED' => 410,
        'QUOTE_EXPIRED' => 410,
        // The address was not found in an area Waysdrop serves: check it, or use another one.
        'ADDRESS_NOT_FOUND' => 422,
        // The country of the address (or the shopper's, when there is none) is not served. Trying again doesn't help.
        'ADDRESS_OUT_OF_SERVICE_AREA' => 422,
        'ADDRESS_PIN_MISMATCH' => 422,
        'ADDRESS_REQUIRED' => 422,
        // The items are sold by more than 10 branches: split them into separate orders.
        'CHECKOUT_STORE_LIMIT' => 422,
        'CURRENCY_UNAVAILABLE' => 422,
        'DELIVERY_OPTIONS_INVALID' => 422,
        // This bag can't be delivered to this address.
        'DELIVERY_UNAVAILABLE' => 422,
        'ITEM_REQUIRED' => 422,
        // Return quote: an item is too heavy to be sent back with Waysdrop.
        'PACKAGE_TOO_HEAVY_FOR_TYPE' => 422,
        'PAYMENT_UNAVAILABLE' => 422,
        // Sign-in: Waysdrop doesn't text numbers of this country. Let the shopper sign in with an email.
        'PHONE_COUNTRY_UNAVAILABLE' => 422,
        'PICKUP_BRANCH_MISMATCH' => 422,
        // This store's orders can't be collected: use DELIVERY.
        'PICKUP_UNAVAILABLE' => 422,
        // 409 when it was switched off since the quote.
        'POD_UNAVAILABLE' => 422,
        // 409 when the offer has ended or its reply time is over, 400 for a malformed amount, reason or note.
        'PRICE_OFFER_REFUSED' => 422,
        'RETURN_URL_NOT_ALLOWED' => 422,
        // Return quote: no road joins the shopper and the store.
        'ROUTE_UNREACHABLE' => 422,
        // The address is farther than the store delivers.
        'STORE_OUT_OF_RANGE' => 422,
        'LOGIN_RATE_LIMITED' => 429,
        // `details.limit` says which limit. It always has a wait except `TOO_MANY_LIVE`:
        // an open offer must be answered or withdrawn first.
        'PRICE_OFFER_LIMIT' => 429,
        'PROMO_RATE_LIMITED' => 429,
        'QUOTE_RATE_LIMITED' => 429,
        // The address could not be looked up: try again.
        'MAPS_UPSTREAM_UNAVAILABLE' => 503,
        'PAYMENT_START_FAILED' => 503,
        // No price or exchange rate right now: try again in a moment. 422 on deliveries and return
        // quotes (the route can't be priced): read the status from the error.
        'PRICING_UNAVAILABLE' => 503,
    ];

    private function __construct()
    {
    }
}
