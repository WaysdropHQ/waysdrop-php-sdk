# Changelog

## Unreleased

Nothing you wrote for 2.6.0 has to change.

- **Who brings a delivery.** `delivery.*` webhooks have a new field, `method`: `courier`, `warehouse`, `store`, or null (a store order not accepted yet, one the shopper collects, or one from before the field). With `store`, the store brings the order itself: `courier` is null and `delivery.assigned` is not sent. New values can be added, so keep a default branch. PHPStan type: `DeliveryMethod` in `Waysdrop\Types\ResponseTypes`, for `$event['data']['object']['method']`.

## 2.6.0 (API 3.1.0) - 2026-12-29

Nothing you wrote for 2.5.0 has to change.

- **Set up webhooks from code.** `$client->webhooks`: `listEventTypes`, `createEndpoint`, `listEndpoints`, `getEndpoint`, `updateEndpoint`, `deleteEndpoint`, `rotateSecret`, `ping`, `listDeliveries`, `getDelivery`, `resendDelivery` and `replay`. Choose which address of yours gets which events, see what was sent, and send it again up to 28 days back. Secret key only; none of it is billed. The answers with a secret are plain arrays: don't log them.
- **Upload package photos.** `$client->uploadImages($files)` takes 1 to 7 images (bytes, a stream or `new \SplFileInfo($path)`) and gives back an address for each, to use as a package's `image`. A file over 9 MB, a HEIC photo, or a file that is not an image is an `InvalidArgumentException` before anything is sent.
- **An idempotency key used again with another body is refused.** The API now answers 409 `IDEMPOTENCY_KEY_REUSED` on `createDeliveryRequest` too, as on `createMultiStopDelivery`, and nothing is created or charged. Before, it gave the first delivery back. To retry, send the same body with the same key. For a new delivery, use a new key.
- **New error codes.** `API_KEY_STORE_SUSPENDED` in `ErrorCodes::COMMON`; `PAYMENT_UNAVAILABLE` and `CURRENCY_UNAVAILABLE` in `WaysdropException::MULTI_STOP_ERROR_STATUS` (`createDeliveryRequest` returns them too). New lists: `ErrorCodes::PAYMENT` (`TOP_UP_OVER_MAXIMUM`, `PAYMENT_UNAVAILABLE`), `ErrorCodes::CANCEL_DELIVERY` and `ErrorCodes::WEBHOOK`.
- `$e->errors` and `$e->quota` are also filled where the API sends them in the other of its two places, as on `$client->webhooks`. The wrong fields are then in `$e->details['errors']` too.
- **New or used.** `condition` on Storefront products and on `catalogue->syncProducts`: `NEW`, `USED` or `null`.
- `credit` on `createPaymentCheckout`: what your wallet gets when the payment is made.
- Fields the API already took, in the bodies you pass: `pinSource`, `gpsAccuracyM`, `gpsFixAt`, `landmark` and `deliveryInstructions` on an origin or destination; `courierIds`; `packageType` and `items` on `getPricing`. `isStale` and `fromSnapshot` are typed on display amounts.
- Docs: leave `callbackUrl` out. Only Waysdrop's own pages are accepted there.

## 2.5.0 (API 3.1.0) - 2026-12-24

2.4.0 was not published on its own; its changes are in 2.5.0.

- **Courier API** for courier companies, in `Waysdrop\Courier`: `CourierClient` with a courier key (`wsc_test_` / `wsc_live_`) and a method for each of the 29 operations (jobs, stops, riders, vehicles, practice). Safe retries with one idempotency key, `CourierError` with a stable `errorCode` and `nextStep`, lists you can `foreach`, photo uploads, and `CourierWebhooks::constructCourierEvent` for the ten typed events, `ping` included. Types and doc comments are made from the API contract. Example: `examples/courier/practice-job.php`.
- The package no longer ships `composer.phar`, the tests or the contract tooling.
- **Safer existing clients** (`Client`, its `storefront`, and `OAuth\Client`):
    - Redirects are not followed: the key, secret or token would go along. A redirect is a `WaysdropException` (`OAuthException` for OAuth) with its status.
    - `var_dump` and `print_r` of a client no longer show the API key or the client secret, and a client cannot be serialised.
    - An answer that is not JSON is a `WaysdropException` / `OAuthException` with the status, never a `JsonException`, and it never repeats the answer's text. An `OAuthException` for a 5xx now has that status, not 500.
    - With your own Guzzle client that has no `timeout`, calls now have one of 30 seconds.
    - With your own Guzzle client that has `http_errors` off, a 4xx or 5xx is now an error too, not a result.
    - A network error is still Guzzle's `ConnectException` / `RequestException`, but the request it holds has no API key or shopper token (and no body on the shopper sign-in routes), and it has no `getPrevious()`.
    - An id or reference that is empty, `.` or `..` is an `InvalidArgumentException`, and `cancelDeliveryRequest` and `deletePackage` now encode theirs: none can reach another route.
    - A `baseUrl` or `issuer` that is not a whole `http(s)` address is refused when the client is made.
    - A `clientSecret`, access token or shopper token with a space, line break or other character that can't be in a header is an `InvalidArgumentException` before anything is sent. It never repeats the value. An API key with a line break at its end is now refused too.
- **Price offers in the Storefront API.** `$client->storefront->priceOffers`: `bounds`, `make`, `list`, `get`, `accept`, `counter`, `decline`, `withdraw`. A signed-in shopper offers your store a lower price on a product whose `takesPriceOffers` is true. Every call takes the shopper token; those that change something also take an idempotency key and need a phone sign-in. Your store answers in Waysdrop.
- **Buy at the agreed price.** `priceOfferId` on the items of `orders->quote` and `orders->create`, when the offer's `canOrder` is true. It is sold at the agreed price or refused (`PRICE_OFFER_UNAVAILABLE`), never at the full price instead. Quote lines and order items have `priceSource` (`LIST`, `OFFER`, `PRICE_OFFER`) and `priceOfferId`.
- **Webhook `price_offer.updated`**, typed (`StorefrontPriceOfferEventObject`).
- New error codes: `PRICE_OFFER_NOT_FOUND`, `PRICE_OFFER_CHANGED`, `PRICE_OFFER_REFUSED`, `PRICE_OFFER_LIMIT`, `PRICE_OFFER_UNAVAILABLE`, `PRICE_OFFER_IN_USE`.
- **Your orders, without a shopper.** `$client->storefront->orders->list($storeId, ['updatedSince' => ..., 'limit' => ..., 'cursor' => ...])`: the orders of a store and its branches placed with any of your API keys, newest first. Use `updatedSince` to catch up after your server was down.
- **Resend the pickup link.** `$client->resendCollectionLink($deliveryId)` sends the pickup contact a new link to confirm the courier's code (1 a minute and 5 a day per pickup). Its codes are in `ErrorCodes::COLLECTION_LINK`.
- **Sign a shopper out.** `$client->storefront->shoppers->signOut($storeId, $shopperToken)` ends the token at once.
- **How long a sign-in lasts.** A shopper token ends 30 minutes after its last use, at the latest 2 hours after sign-in: `expiresAt` and `sessionEndsAt` on `shoppers->verify` and `shoppers->me`.
- **Sell from a branch.** Stock rows have `branchProductId` and `branchVariantId`: quote and order with them.
- **Match payments.** `checkoutId` and `paymentReference` on placed orders, order lists and orders.
- **Clearer errors.** `WaysdropException` has `$errors` (each wrong field of a `VALIDATION_FAILED`), `$nextStep` and `$correlationId` (a new last constructor argument, optional). `ErrorCodes::COMMON` lists the codes any `/api/*` call can return: a missing, wrong or expired key, limits, `PAYLOAD_TOO_LARGE`, `UNSUPPORTED_MEDIA_TYPE`, `MAINTENANCE` and `SERVICE_BUSY`. `ErrorCodes::STOREFRONT` now has every code a quote, an order, a sign-in or a price offer can answer; `PRICING_UNAVAILABLE` is 503 there, and 422 on deliveries and return quotes. `ErrorCodes::DELIVERY_REQUEST` has the two codes only `createDeliveryRequest` returns.
- **`createDeliveryRequest` answers are typed further:** `engine`, `payment` (`DeliveryRequestPayment`) and `quote.total`. `payment.method` is how the delivery was paid; a retry leaves it out when you owed nothing.
- **Deprecated:** `fx.source` of a wallet debit on `createMultiStopDelivery`. It is still sent; don't use it.
- Also new on Storefront answers: `closedUntil` on stores and branches, `closedUntil` and `closedUntilLabel` on a quote's `opening`, `lon` on a branch's `location`, `kind` on a quote's offers and progress, `reason` on a quote line's `issue`, and the refund states `DECLINED` and `NEEDS_SUPPORT`.
- Docs: `STORE_NOT_TRADING` does not stop reads of orders, returns, price offers and `shoppers->me`.

## 2.4.0 (API 3.1.0) - 2026-12-23

- **Safe retries on `createDeliveryRequest`.** A third, optional argument `$idempotencyKey` sends `Idempotency-Key` on `POST /api/request`. Use one per delivery and send the same key on every retry: a repeat returns the first delivery and charges nothing again. Never reuse a key for another delivery. The key is `^[A-Za-z0-9_.:-]{1,255}$`, checked before any request, as on the other calls. Calls without a key are unchanged, and every one of them creates a delivery. A malformed key throws `InvalidArgumentException`.

## 2.3.0 (API 3.1.0) - 2026-12-21

- **Webhooks v2 verification:** `Webhooks::verifyWebhookV2($rawBody, $header, $secrets, $toleranceSeconds = 300, $now = null)` and `Webhooks::constructWebhookEventV2(...)` (verify, then decode) check the `Waysdrop-Signature` header (`t=<unix seconds>,v1=<hex>[,v1=<hex>]`) against the raw body with `hash_equals`. Several secrets are accepted for a rotation. A failure throws `WebhookSignatureException` with `$reason` (`MISSING_HEADER`, `NO_SECRETS`, `MALFORMED_HEADER`, `TIMESTAMP_OUT_OF_TOLERANCE`, `SIGNATURE_MISMATCH`, `INVALID_JSON`); bad options throw `InvalidArgumentException`. Same algorithm and vectors as the Node SDK. `verifySignature` (the v1 API-key webhooks) is unchanged.

## 2.2.0 (API 3.1.0)

- **Storefront API** as `$client->storefront`, grouped as `catalogue` (stores, branches, products, offers, product sync), `stock` (read, and set with `expected`), `shoppers` (sign-in code, verify, `me`), `orders` (quote, create, get) and `returns` (get, quote, book). Request and response shapes are PHPStan types in `Types\StorefrontTypes` (a stock row, a bag item, a delivery and a sign-in contact are unions of the valid shapes).
- The shopper token is passed per call (`$shopperToken`, sent as `X-Shopper-Token`); routes that need it throw `InvalidArgumentException` without one, before any request. `stock->set()`, `catalogue->syncProducts()`, `orders->create()` and `returns->book()` need an `$idempotencyKey`, checked the same way. A key in `$page` or `$params` that a call does not take is refused.
- `ErrorCodes::STOREFRONT` (each Storefront `details.code` with its HTTP status). A store that is suspended, inactive or switched off is `403 STORE_NOT_TRADING` on every call except `catalogue->listStores()`.
- Storefront webhook v2 types: `Webhooks::STOREFRONT_EVENT_TYPES` and `Webhooks::isStorefrontWebhookEvent()`.
- Docs: `expected` on a stock row is compared with the listed `available` (min(product, variant) for a variant capped by its product), read under the lock, and a `CONFLICT` row carries that current figure. The offers list holds only live offers your store pays for (audiences `EVERYONE` and `PAST_BUYERS`), so a page can be short.

## 2.1.0 (API 3.0.0)

- **Multi-stop deliveries:** `quoteMultiStopDelivery($body)` (`POST /api/deliveries/quote`) and `createMultiStopDelivery($body, $idempotencyKey, $currency = null)` (`POST /api/deliveries`, `Idempotency-Key` required and checked before any request). Request shapes (PHPStan, in `ResponseTypes`): a quote **or** stops, `WALLET` with `walletCurrency` or `CHECKOUT` with `callbackUrl`, `SCHEDULED` only with a `slot`, and a `CourierChoice` that requires each mode's id.
- **Typed errors:** `RecipientPhoneRequiredException` (422 `RECIPIENT_PHONE_REQUIRED`, with `$field`, `reason()` and `$dropoffIndex`), `WaysdropException::MULTI_STOP_ERROR_STATUS`, `WaysdropException::isCode($e, $code)`, and `WaysdropException::field()`, `reason()` and `$retryAfterSeconds` (from `Retry-After`; a new last constructor argument, so existing callers keep working).
- **Money:** `MoneyWire` / `MoneyInput` in integer minor units (strings), with `Money::parseMinorUnits` (returns the validated digit string, as PHP ints overflow) and `Money::minorUnits`.
- **Reads:** `DeliveryDetail` gains `engine`, and on `V2` `stops` (`DeliveryStop`, the same object as `delivery.stop.*` webhooks), `planVersion` and `outcome`. `ListDeliveriesResponse['data']` is now `list<DeliveryListItem>` (the summary the API returns, with `engine` and `stopCount`); it was typed as `list<DeliveryDetail>`. `getDelivery` percent-encodes the id.
- **Type fixes to match the server:** `DeliveryType` is `P2P | ORDER | ERRAND`; `RouteType` is the server's enum (`INTER_CITY`, `INTER_STATE`, `INTER_REGION`, `INTER_COUNTRY`, `INTER_CONTINENT`); `DeliveryStatus` has the server's thirteen values. They were plain `string`.
- `WaysdropException` is no longer `final` (needed to subclass it), so `RecipientPhoneRequiredException` can extend it.

## 2.0.0 (API 3.0.0)

- **Breaking:** package `size` is removed from `DeliveryPackage` (the API answers a body carrying it with `400 PACKAGE_SIZE_REMOVED`).
- `PackageWeightInput` (`weight: {value, unit}`, required on create; `kg`, `g`, `lb`, `t` or `l`) and `DeliveryPackage.weightDetail`.
- `WaysdropException::apiCode()`: the API's machine-readable code from `details.code`.

## 1.1.0

- OAuth namespace `Waysdrop\OAuth\Client` with PKCE helpers

## 1.0.1

- Comprehensive README with full API reference and examples

## 1.0.0

- Initial release: Partner API client (18 endpoints) + webhook verify/parse
- PHPStan response type aliases for all Partner API methods
