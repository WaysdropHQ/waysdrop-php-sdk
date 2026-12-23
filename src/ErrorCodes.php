<?php

declare(strict_types=1);

namespace Waysdrop;

/**
 * `details.code` values by route family, each with its HTTP status. The API adds codes over
 * time: match on these, and fall back on `WaysdropException::$statusCode` for any other.
 */
final class ErrorCodes
{
    /**
     * The Storefront routes (`$client->storefront`, API 3.1.0). A code shared with
     * `WaysdropException::MULTI_STOP_ERROR_STATUS` has the same status in both. Row results of a
     * stock push or a product sync are not errors: read each row's `status`. `STORE_NOT_TRADING`
     * (a store that is suspended, inactive or switched off) comes back from every catalogue,
     * stock and product-sync call except `listStores()`.
     */
    public const STOREFRONT = [
        'CONTACT_REQUIRED' => 400,
        'IDEMPOTENCY_KEY_INVALID' => 400,
        'IDEMPOTENCY_KEY_REQUIRED' => 400,
        'INVALID_CURSOR' => 400,
        'LOGIN_CODE_INVALID' => 400,
        'STOPS_INVALID_INPUT' => 400,
        'SHOPPER_TOKEN_INVALID' => 401,
        'INSUFFICIENT_FUNDS' => 402,
        'PASSWORD_LOGIN_REQUIRED' => 403,
        'PHONE_REQUIRED' => 403,
        'STORE_NOT_TRADING' => 403,
        'BRANCH_NOT_FOUND' => 404,
        'ORDER_NOT_FOUND' => 404,
        'PRICE_OFFER_NOT_FOUND' => 404,
        'PRODUCT_NOT_FOUND' => 404,
        'QUOTE_NOT_FOUND' => 404,
        'STORE_NOT_FOUND' => 404,
        'IDEMPOTENCY_KEY_REUSED' => 409,
        'IDEMPOTENCY_REQUEST_IN_PROGRESS' => 409,
        'IDEMPOTENCY_RESPONSE_UNAVAILABLE' => 409,
        'INSUFFICIENT_STOCK' => 409,
        'PRICE_OFFER_CHANGED' => 409,
        'PRICE_OFFER_IN_USE' => 409,
        'PRICE_OFFER_UNAVAILABLE' => 409,
        'RETURN_FEE_DUE' => 409,
        'RETURN_IN_APP' => 409,
        'RETURN_NOT_ELIGIBLE' => 409,
        'RETURN_TERMS_CHANGED' => 409,
        'TOTAL_CHANGED' => 409,
        'QUOTE_EXPIRED' => 410,
        'ADDRESS_PIN_MISMATCH' => 422,
        'ADDRESS_REQUIRED' => 422,
        'CURRENCY_UNAVAILABLE' => 422,
        'DELIVERY_OPTIONS_INVALID' => 422,
        'ITEM_REQUIRED' => 422,
        'PAYMENT_UNAVAILABLE' => 422,
        'PICKUP_BRANCH_MISMATCH' => 422,
        'POD_UNAVAILABLE' => 422,
        // 409 when the offer has ended or its reply time is over, 400 for a malformed amount, reason or note.
        'PRICE_OFFER_REFUSED' => 422,
        'RETURN_URL_NOT_ALLOWED' => 422,
        'LOGIN_RATE_LIMITED' => 429,
        'PRICE_OFFER_LIMIT' => 429,
        'PROMO_RATE_LIMITED' => 429,
        'QUOTE_RATE_LIMITED' => 429,
        'PAYMENT_START_FAILED' => 503,
    ];

    private function __construct()
    {
    }
}
