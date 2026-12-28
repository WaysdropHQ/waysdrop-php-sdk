# waysdrop/sdk (PHP)

Official Waysdrop SDK for PHP 8.1+.

Partner API (`/api/*`), the [Courier API](#courier-api-run-a-courier-company) for courier companies (namespace `Waysdrop\Courier`), webhook helpers, and **OAuth** (Sign in with Waysdrop) in namespace `Waysdrop\OAuth`.

```bash
composer require waysdrop/sdk
```

## Authentication

API keys are sent as the `api-key` header.

| Key type | Prefix                                        | Default base URL                                                                |
| -------- | --------------------------------------------- | ------------------------------------------------------------------------------- |
| Secret   | `wsp_live_` / `wsp_staging_` + 64 hex         | staging → `https://staging-api.waysdrop.com`, live → `https://api.waysdrop.com` |
| Public   | `wsp_pub_live_` / `wsp_pub_staging_` + 64 hex | same                                                                            |

```php
use Waysdrop\Util;

Util::inferKeyType($apiKey); // "secret" | "public"
```

### Public API keys (v1.2+)

Public keys work in the browser on quote/geo and payment routes (configure **allowed origins** in the dashboard). Deliveries, wallet, and packages require the **secret** key on your backend.

## Client

```php
<?php

use Waysdrop\Client;

$client = new Client(
    apiKey: getenv('WAYSDROP_API_KEY'),
    displayCurrency: 'NGN',
    correlationId: 'req-7f3a9c21', // optional: 8 to 64 letters, digits, _ or -
);

$account = $client->getAccount();
```

Failures throw `Waysdrop\WaysdropException` (`statusCode`, `details`, `quota`, `path`, `retryAfterSeconds`, `errors`, `nextStep`, `correlationId`, `apiCode()`, `field()`, `reason()`). A 422 `RECIPIENT_PHONE_REQUIRED` throws the subclass `Waysdrop\RecipientPhoneRequiredException`.

```php
use Waysdrop\RecipientPhoneRequiredException;
use Waysdrop\WaysdropException;

try {
    $client->createMultiStopDelivery($body, $idempotencyKey);
} catch (RecipientPhoneRequiredException $e) {
    error_log("Add a phone to drop-off {$e->dropoffIndex} ({$e->field})");
} catch (WaysdropException $e) {
    if (WaysdropException::isCode($e, 'INSUFFICIENT_FUNDS')) {
        // Top up the merchant wallet; nothing was charged.
    } elseif (WaysdropException::isCode($e, 'IDEMPOTENCY_REQUEST_IN_PROGRESS')) {
        // Retry the same call, with the same key, after $e->retryAfterSeconds.
    } else {
        foreach ($e->errors as ['field' => $field, 'message' => $message]) {
            error_log("{$field}: {$message}");
        }
        error_log("{$e->statusCode} {$e->apiCode()} {$e->getMessage()} {$e->nextStep} {$e->correlationId}");
    }
}
```

`apiCode()` is `details.code` (`WaysdropException::MULTI_STOP_ERROR_STATUS` lists the multi-stop codes with their status), `field()` and `reason()` are `details.field` and `details.reason`, and `retryAfterSeconds` comes from `Retry-After`. New codes can appear: fall back on `statusCode`.

`ErrorCodes::COMMON` has the codes any `/api/*` call can return, and `ErrorCodes::STOREFRONT` those of the Storefront API. `PRICING_UNAVAILABLE` is 422 on a delivery or a return quote (sending it again does not help) and 503 on the rest of the Storefront (try again in a moment).

| Status | `apiCode()` | What to do |
| ------ | ----------- | ---------- |
| 400 | `VALIDATION_FAILED` | Fix the fields in `$e->errors` (`field`, `message`). It is empty when no single field is wrong, such as a body that is not JSON: read `$e->getMessage()`. |
| 401, 403 | `API_KEY_...`, `SECRET_KEY_IN_BROWSER` | The key is missing, wrong, expired, switched off or not allowed here. `$e->nextStep` says what to do. |
| 402 | `API_BILLING_UNPAID` | Top up your merchant wallet. |
| 413, 415 | `PAYLOAD_TOO_LARGE`, `UNSUPPORTED_MEDIA_TYPE` | Change the request. Sending it again does not help. |
| 429 | `RATE_LIMITED`, `QUOTA_EXCEEDED`, and the Storefront's limits | Wait `$e->retryAfterSeconds`. Only a `PRICE_OFFER_LIMIT` with `$e->details['limit']` `TOO_MANY_LIVE` has none: an open offer must be answered or withdrawn first. |
| 503 | `MAINTENANCE` | Nothing was done. Send it again after `$e->retryAfterSeconds`, with the same idempotency key. |
| 503 | `SERVICE_BUSY` | The problem is on our side. Keep the key and the shopper token, and try again after `$e->retryAfterSeconds`, with the same idempotency key. |

`$e->nextStep` is always there on a refused key, `MAINTENANCE`, `SERVICE_BUSY` and the 429s above. It is for you and your team: don't show it to shoppers. Log `$e->correlationId`, and send it to Waysdrop support when you need help.

An answer that is not JSON (a proxy's error page) or a redirect is a `WaysdropException` too, with its `statusCode` and no `apiCode()`.

---

## API reference

### Account

| Method         | HTTP               | PHPStan return   |
| -------------- | ------------------ | ---------------- |
| `getAccount()` | `GET /api/account` | `AccountSummary` |

### Locations

| Method                           | HTTP                 | Parameters |
| -------------------------------- | -------------------- | ---------- |
| `listCountries(?search, ?limit)` | `GET /api/countries` | optional   |
| `listStates(?search, ?limit)`    | `GET /api/states`    | optional   |
| `listCities(?search, ?limit)`    | `GET /api/cities`    | optional   |

### Routing & pricing

| Method                                        | HTTP                   |
| --------------------------------------------- | ---------------------- |
| `getRoute(array $origin, array $destination)` | `POST /api/route`      |
| `listFleetTypes()`                            | `GET /api/fleet-types` |
| `getPricing(array $body, ?string $currency)`  | `POST /api/pricing`    |

```php
$pricing = $client->getPricing([
    'origin' => ['address' => 'Ikeja, Lagos'],
    'destination' => ['address' => 'Lekki, Lagos'],
    'packagesId' => ['package-uuid'],
    'courierSelection' => 'ANYONE',
], 'NGN');
```

### Packages

| Method                                                  | HTTP                      |
| ------------------------------------------------------- | ------------------------- |
| `createOrUpdatePackage(array $body, ?string $currency)` | `POST /api/package`       |
| `deletePackage(string $packageId)`                      | `DELETE /api/package/:id` |
| `listPackages(?string $currency)`                       | `GET /api/packages`       |

### Deliveries

| Method                                                  | HTTP                           |
| ------------------------------------------------------- | ------------------------------ |
| `createDeliveryRequest(array $body, ?string $currency, ?string $idempotencyKey)` | `POST /api/request`            |
| `cancelDeliveryRequest(string $deliveryId)`             | `POST /api/request/:id/cancel` |
| `resendCollectionLink(string $deliveryId)`              | `POST /api/deliveries/:id/collection-link` |
| `listDeliveries(array $params = [])`                    | `GET /api/deliveries`          |
| `getDelivery(string $deliveryId, ?string $currency)`    | `GET /api/deliveries/:id`      |

To make a retry of a create safe, pass one `$idempotencyKey` per delivery and send the same key on every retry: a repeat returns the first delivery and charges nothing again.

A new delivery's answer has `engine`, `payment` (what you paid, or still have to) and `quote['total']` (the whole fee). They are absent when `externalReference` matched an older delivery.

`resendCollectionLink` sends the pickup contact a new link to confirm the courier's code, when they lost it (1 a minute and 5 a day per pickup). It answers `sentTo` and `expiresAt`. Its codes are in `ErrorCodes::COLLECTION_LINK`; on `COLLECTION_LINK_LIMIT`, wait `$e->retryAfterSeconds`.

Pass query params to `listDeliveries` as keys: `status`, `search`, `page`, `limit`, `currency`.

### Multi-stop deliveries

Up to 10 pickups and 20 drop-offs (21 stops) as **one delivery for one courier**. Quote first (free), then book the quote, or book the stops directly. Secret key only.

| Method                                                                          | HTTP                         | Returns                   |
| ------------------------------------------------------------------------------- | ---------------------------- | ------------------------- |
| `quoteMultiStopDelivery(array $body)`                                           | `POST /api/deliveries/quote` | `MultiStopQuote`          |
| `createMultiStopDelivery(array $body, string $idempotencyKey, ?string $currency)` | `POST /api/deliveries`       | `MultiStopDeliveryResult` |

```php
use Waysdrop\Money;
use Waysdrop\RecipientPhoneRequiredException;

// 1. Packages carry their weight: ['value' => ..., 'unit' => ...] with kg, g, lb, t or l.
$shoes = $client->createOrUpdatePackage(['name' => 'Shoes', 'quantity' => 1, 'weight' => ['value' => '1.2', 'unit' => 'kg']]);
$rice = $client->createOrUpdatePackage(['name' => 'Rice', 'quantity' => 2, 'weight' => ['value' => '25', 'unit' => 'kg']]);

// 2. Quote: refs name your pickups and packages; each package is collected once and delivered once.
$quote = $client->quoteMultiStopDelivery([
    'pickups' => [[
        'ref' => 'shop',
        'address' => ['address' => '12 Allen Avenue, Ikeja, Lagos'],
        'packages' => [
            ['ref' => 'shoes', 'packageId' => $shoes['id']],
            ['ref' => 'rice', 'packageId' => $rice['id']],
        ],
    ]],
    'dropoffs' => [
        [
            'address' => ['address' => '45 Admiralty Way, Lekki, Lagos'],
            'recipient' => ['name' => 'Ada Obi', 'phone' => '+2348000000000'],
            'packageRefs' => ['shoes'],
        ],
        [
            'address' => ['address' => '7 Awolowo Road, Ikoyi, Lagos'],
            'recipient' => ['name' => 'Tunde Bello', 'phone' => '+2348000000001'],
            'packageRefs' => ['rice'],
            // Collect NGN 15,000.00 for the goods before handing over.
            'payOnDelivery' => ['amount' => Money::minorUnits(1_500_000, 'NGN')],
        ],
    ],
]);
// $quote['total'] is ['amountMinor' => '750000', 'currency' => 'NGN']: integer minor units.
echo Money::parseMinorUnits($quote['total']); // "750000" (a string: PHP ints overflow)

// 3. Book it within 15 minutes. One idempotency key per booking; reuse it on every retry.
$idempotencyKey = bin2hex(random_bytes(16)); // any key matching ^[A-Za-z0-9_.:-]{1,255}$
try {
    $booked = $client->createMultiStopDelivery(
        ['quoteId' => $quote['quoteId'], 'payment' => ['method' => 'WALLET'], 'externalReference' => 'order-48291'],
        $idempotencyKey,
    );
    if (($booked['payment']['status'] ?? null) === 'PENDING') {
        // CHECKOUT: send your customer to $booked['payment']['checkoutUrl']
    }
    $delivery = $client->getDelivery($booked['delivery']['id']);
    if (($delivery['engine'] ?? null) === 'V2') {
        foreach ($delivery['stops'] as $stop) {
            echo $stop['kind'], ' ', $stop['status'], "\n";
        }
    }
} catch (RecipientPhoneRequiredException $e) {
    // A drop-off needs its delivery code but has no phone: $e->field, $e->dropoffIndex
}
```

- **Either/or:** send `quoteId` (the price you were quoted) **or** `pickups` and `dropoffs` (priced now). Arrays are sent as given: the PHPStan shapes (`CreateMultiStopDelivery`, `DeliveryStopsRequest`, ...) describe a stop option beside a `quoteId`, `callbackUrl` with `WALLET`, and a `SCHEDULED` time without a `slot` as invalid, and the server answers 400 for them. The only checks in the SDK are the idempotency key (`\InvalidArgumentException`) and the `Money` helpers.
- **Delivery codes:** each drop-off completes with its recipient's code, so each needs `recipient.phone` (or `address.contactPhone`). `requireDeliveryProofCode: false` turns codes off, except when any drop-off has `payOnDelivery`. Otherwise the create is a 422 `RecipientPhoneRequiredException`. The quote checks only pay-on-delivery drops, because the code setting comes with the create.
- **One courier:** drop-offs with a different `fleetTypeId`, timing or `courier` are 400 `STOPS_INVALID_INPUT` (`reason()`: `VEHICLES_DIFFER`, `TIMING` or `COURIERS_DIFFER`). Book them as separate deliveries.
- **Money** is `MoneyWire` (`amountMinor` is an integer string). Use `Money::parseMinorUnits` and `Money::minorUnits`; never parse it as a float.
- **Reads:** `getDelivery` returns `engine`. A `V2` delivery has `stops` (visiting order), `planVersion` and `outcome` (`ALL`, `SOME` or `NONE` of the drop-offs completed, once delivered). `listDeliveries` items have `engine` and `stopCount`.

### Storefront (sell your own store on your own site)

`$client->storefront` is the Storefront API (`/api/stores`, API 3.1.0): your account's own stores only, secret key only, from your server. Lists are `['items' => [...], 'page' => ['limit' => ..., 'nextCursor' => ...]]`; pass `nextCursor` back as `cursor`. Money is `['amountMinor' => ..., 'currency' => ...]` (use `Money::parseMinorUnits`). These routes never take the client's display currency: pass `currency` where a call has it. A key in `$page` or `$params` that the call does not take is refused (`InvalidArgumentException`), because the routes answer 400 to unknown query fields. A malformed `$idempotencyKey`, or an empty `$shopperToken` where a route needs one, throws `InvalidArgumentException` before any request. The shopper token is sent as `X-Shopper-Token`, never in the URL.

| SDK method                                                               | HTTP                                    | Returns                         |
| ------------------------------------------------------------------------ | --------------------------------------- | ------------------------------- |
| `catalogue->listStores(array $page = [])`                                | `GET /api/stores`                       | page of `StorefrontStore`       |
| `catalogue->getStore($storeId)`                                          | `GET /api/stores/{storeId}`             | `StorefrontStore`               |
| `catalogue->listBranches($storeId, array $page = [])`                    | `GET .../branches`                      | page of `StorefrontBranch`      |
| `catalogue->listProducts($storeId, array $params = [])`                  | `GET .../products`                      | page of `StorefrontProduct`     |
| `catalogue->getProduct($storeId, $idOrSlug, ?string $currency = null)`   | `GET .../products/{idOrSlug}`           | `StorefrontProduct`             |
| `catalogue->listOffers($storeId, array $params = [])`                    | `GET .../offers`                        | page of `StorefrontOffer`       |
| `catalogue->syncProducts($storeId, array $body, string $idempotencyKey)` | `POST .../products/sync`                | `StorefrontProductSyncResult`   |
| `stock->list($storeId, $branchId, array $page = [])`                     | `GET .../branches/{branchId}/stock`     | page of `StorefrontBranchStock` |
| `stock->set($storeId, $branchId, array $rows, string $idempotencyKey)`   | `PUT .../branches/{branchId}/stock`     | `StorefrontStockPushResult`     |
| `shoppers->sendCode($storeId, array $body)`                              | `POST .../shoppers/login-code`          | `StorefrontLoginCodeSent`       |
| `shoppers->verify($storeId, array $body)`                                | `POST .../shoppers/verify`              | `StorefrontShopperSession`      |
| `shoppers->me($storeId, string $shopperToken, array $page = [])`         | `GET .../shoppers/me`                   | `StorefrontShopper`             |
| `shoppers->signOut($storeId, string $shopperToken)`                      | `POST .../shoppers/sign-out`            | `['signedOut' => true]`         |
| `orders->quote($storeId, array $body, ?string $shopperToken = null)`     | `POST .../quote`                        | `StorefrontBagQuote`            |
| `orders->create($storeId, array $body, string $shopperToken, string $idempotencyKey)` | `POST .../orders`          | `StorefrontOrderPlaced`         |
| `orders->get($storeId, $orderId, ?string $shopperToken = null)`          | `GET .../orders/{orderId}`              | `StorefrontOrder`               |
| `orders->list($storeId, array $params = [])`                             | `GET .../orders`                        | page of `StorefrontOrderListItem` |
| `priceOffers->bounds($storeId, array $item, string $shopperToken)`       | `GET .../price-offers/bounds`           | `StorefrontPriceOfferBounds`    |
| `priceOffers->make($storeId, array $body, string $shopperToken, string $idempotencyKey)` | `POST .../price-offers` | `StorefrontPriceOffer` |
| `priceOffers->list($storeId, string $shopperToken, array $page = [])`    | `GET .../price-offers`                  | page of `StorefrontPriceOffer`  |
| `priceOffers->get($storeId, $offerId, string $shopperToken)`             | `GET .../price-offers/{offerId}`        | `StorefrontPriceOffer`          |
| `priceOffers->accept` / `counter` / `decline` / `withdraw`               | `POST .../price-offers/{offerId}/...`   | `StorefrontPriceOffer`          |
| `returns->get($storeId, $orderId, string $shopperToken)`                 | `GET .../orders/{orderId}/return`       | `StorefrontReturn`              |
| `returns->quote($storeId, $orderId, array $body, string $shopperToken)`  | `POST .../orders/{orderId}/return/quote` | `StorefrontReturnQuote`        |
| `returns->book($storeId, $orderId, array $body, string $shopperToken, string $idempotencyKey)` | `POST .../orders/{orderId}/return` | `StorefrontReturn` |

A store that is suspended, inactive or switched off answers `403 STORE_NOT_TRADING` (`WaysdropException::isCode($e, 'STORE_NOT_TRADING')`). These calls still work: `catalogue->listStores`, `shoppers->me`, `shoppers->signOut`, `orders->get`, `orders->list`, `returns`, and reading price offers.

```php
use Waysdrop\WaysdropException;

$sf = $client->storefront;
$storeId = '0193b2f4-0000-7000-8000-00000000b001';

// Stock: send `expected` (the count you read) so a sale on Waysdrop since then is never undone.
$pushed = $sf->stock->set($storeId, $storeId, [['sku' => 'BX-M-BLK', 'available' => 7, 'expected' => 5]], bin2hex(random_bytes(16)));
foreach ($pushed['items'] as $row) {
    if ($row['status'] === 'CONFLICT') {
        // $row['index']: Waysdrop's count is now $row['available']; read again
    }
}

// Sign the shopper in, quote, order.
$sent = $sf->shoppers->sendCode($storeId, ['phone' => '+2348000000000', 'shopperIp' => $ip]);
$token = $sf->shoppers->verify($storeId, ['phone' => '+2348000000000', 'loginId' => $sent['loginId'], 'code' => $code])['shopperToken'];

$items = [['variantId' => '0193b2f4-0000-7000-8000-00000000e301', 'quantity' => 1]];
$delivery = ['method' => 'DELIVERY', 'address' => ['address' => '1 Example Road, Ikeja'], 'speed' => 'STANDARD'];
$quote = $sf->orders->quote($storeId, ['items' => $items, 'delivery' => $delivery], $token);

$checkoutKey = bin2hex(random_bytes(16)); // one per checkout, reused on every retry
try {
    $placed = $sf->orders->create($storeId, [
        'items' => $items,
        'delivery' => $delivery,
        'expectedTotalMinor' => $quote['expectedTotalMinor'],
        'currency' => $quote['currency'],
        'returnUrl' => 'https://shop.example/thanks',
        'cancelUrl' => 'https://shop.example/bag',
    ], $token, $checkoutKey);
    // send the shopper to $placed['paymentUrl']; on return, read the order: the return is not proof of payment
} catch (WaysdropException $e) {
    if (WaysdropException::isCode($e, 'TOTAL_CHANGED')) {
        // quote again and show the new total
    }
}
```

**Sign-in.** A shopper token ends 30 minutes after its last use (`expiresAt`), and at the latest 2 hours after sign-in (`sessionEndsAt`). It never changes. Staging sends no code: it is always `000000`. When the shopper signs out of your site, end the token:

```php
try {
    $sf->shoppers->signOut($storeId, $token);
} catch (WaysdropException $e) {
    // SHOPPER_TOKEN_INVALID: it had ended already. Anything else: it may still work, so send it again.
    if (!WaysdropException::isCode($e, 'SHOPPER_TOKEN_INVALID')) {
        throw $e;
    }
}
```

**Orders you missed.** Webhooks tell you when an order changes. If your server was down, ask for what changed since your last good read:

```php
$updatedSince = $lastReadAt->modify('-1 minute'); // $lastReadAt is a DateTimeImmutable; a minute back, so nothing is missed
$cursor = null;
do {
    // The same `updatedSince` on every page.
    $params = ['updatedSince' => $updatedSince, 'limit' => 50] + ($cursor === null ? [] : ['cursor' => $cursor]);
    ['items' => $orders, 'page' => $page] = $sf->orders->list($storeId, $params);
    foreach ($orders as $order) {
        saveOrder($order); // yours: an order can come twice, so save by $order['orderId']
    }
    $cursor = $page['nextCursor'];
} while ($cursor !== null);
```

It lists the orders of the store and its branches placed with any of your account's API keys, newest first, without anything about the shopper.

**Match the payment.** `orders->create` gives a `checkoutId` and a `paymentReference`. Save them: the shopper comes back to your `returnUrl` with `?ref=<paymentReference>`, and orders carry both. Coming back is not proof of payment.

**Sell from a branch.** A product's own ids sell from the main store. To sell from a branch, quote and order with the ids of its stock row:

```php
foreach ($sf->stock->list($storeId, $branchId)['items'] as $row) {
    if ($row['sku'] === 'BX-M-BLK' && $row['stockState'] !== 'SOLD_OUT') {
        $item = $row['branchVariantId'] !== null
            ? ['variantId' => $row['branchVariantId'], 'quantity' => 1]
            : ['productId' => $row['branchProductId'], 'quantity' => 1];
        $fromBranch = $sf->orders->quote($storeId, ['items' => [$item]]);
        break;
    }
}
```

- **One thing per request shape** (PHPStan shapes in `Types\StorefrontTypes`; the SDK sends what you give it): a stock row names one of `sku`, `variantId` and `productId` (the server answers `ONE_IDENTIFIER` otherwise); a bag item is a `variantId` (with an optional `productId`) or a `productId` alone; a delivery is `DELIVERY` (no date or slot), `DELIVERY` with `speed: SCHEDULED` plus `date` and `slot`, or `PICKUP` (`branchId` and `notes` only); a sign-in contact is exactly one of `phone` and `email`. An empty map such as a variant's `options` encodes as `[]`: send `new \stdClass()` instead.
- **Row results are not errors:** `stock->set()` and `catalogue->syncProducts()` answer 200 even when rows fail; read each row's `status` and `error`.
- **Errors:** `ErrorCodes::STOREFRONT` maps each `details.code` to its HTTP status, with what to do about the less obvious ones; see also the [error table](#client) above.
- **Webhooks (v2):** `Webhooks::STOREFRONT_EVENT_TYPES` (`product.updated`, `product.deleted`, `inventory.updated`, `offer.updated`, `store.updated`, `price_offer.updated`). After you verify the signature of the raw body, `Webhooks::isStorefrontWebhookEvent($event, 'inventory.updated')` checks the type of a decoded event (a type check only). An `inventory.updated` id is `<branchId>:<item id>`, not a UUID. On `store.updated`, read every list in `data.object.reload` again.
- **Money in webhooks:** on `order.*` and `payment.*`, `total` and the other amounts are in US dollars. What the shopper pays is in `charge`, in their currency (null on an old order). `orders->get` gives you the whole order in that currency.

### Wallet & payments

| Method                                                  | HTTP                                            |
| ------------------------------------------------------- | ----------------------------------------------- |
| `getWallet(?string $currency)`                          | `GET /api/wallet`                               |
| `createPaymentCheckout(array $body, ?string $currency)` | `POST /api/payments/checkout`                   |
| `getPaymentByExternalReference(string $ref)`            | `GET /api/payments/by-external-reference/{ref}` |

Include `externalReference` in checkout / delivery bodies for idempotent reconciliation.

### FX

| Method                                                     | HTTP                     |
| ---------------------------------------------------------- | ------------------------ |
| `getExchangeRate(string $from, string $to)`                | `GET /api/exchange-rate` |
| `convertCurrency(float $amount, string $from, string $to)` | `GET /api/convert`       |

---

## Webhooks

Static helpers on `Waysdrop\Webhooks`:

```php
use Waysdrop\Webhooks;

if (!Webhooks::verifySignature($rawBody, $_SERVER['HTTP_X_WAYSDROP_SIGNATURE'] ?? null, $apiKey)) {
    http_response_code(401);
    exit('Invalid signature');
}

$envelope = Webhooks::parseWebhook($rawBody);
// $envelope['event'], $envelope['data']
```

### Webhooks v2 (`Waysdrop-Signature`)

v2 deliveries are signed per endpoint: the header is `t=<unix seconds>,v1=<hex>[,v1=<hex>]`, where `v1` is the lowercase hex HMAC-SHA256 (key: the whole `whsec_...` secret string, prefix included) of `"<t>.<raw body>"`. Verify the **raw** request body (the exact bytes received), never a re-encoded one.

```php
use Waysdrop\WebhookSignatureException;
use Waysdrop\Webhooks;

try {
    $event = Webhooks::constructWebhookEventV2(
        file_get_contents('php://input'),
        $_SERVER['HTTP_WAYSDROP_SIGNATURE'] ?? null,
        [getenv('WAYSDROP_WEBHOOK_SECRET') ?: null, getenv('WAYSDROP_WEBHOOK_SECRET_PREVIOUS') ?: null],
    );
} catch (WebhookSignatureException $e) {
    // $e->reason: MISSING_HEADER, NO_SECRETS, MALFORMED_HEADER,
    // TIMESTAMP_OUT_OF_TOLERANCE, SIGNATURE_MISMATCH or INVALID_JSON
    http_response_code(400);
    exit;
}
```

- `Webhooks::verifyWebhookV2($rawBody, $header, $secrets, $toleranceSeconds = 300, $now = null)` only verifies; `constructWebhookEventV2` verifies, then decodes the body (`INVALID_JSON` when it is signed but not a UTF-8 JSON object or list).
- `$secrets` is one secret, a list, or `null`. Pass every live secret during a rotation (current and previous): the header carries one `v1` per active secret, and every secret is compared with every `v1` in constant time (`hash_equals`). Empty or unset secrets are skipped (none left is `NO_SECRETS`).
- The timestamp must be within `$toleranceSeconds` (default 300, both past and future). `$now` returns unix **seconds**, for tests. A bad option throws `InvalidArgumentException`, never passes.
- The exception message never contains the body, the header, a signature or a secret. Do not log them either. `WebhookSignatureException::is($e, $reason = null)` checks the type and optionally the reason.
- `Webhooks::verifySignature` (the v1 API-key webhooks) is unchanged.

---

## Types

Response shapes are documented as PHPStan aliases in `Waysdrop\Types\ResponseTypes` and referenced on each client method.

---

## Courier API (run a courier company)

For companies whose riders deliver on Waysdrop: get job requests, accept them, choose the rider, finish each stop. It has its own namespace, its own client and its own key. Nothing here uses the Partner API client.

```php
use Waysdrop\Courier\CourierClient;

$courier = new CourierClient(getenv('WAYSDROP_COURIER_KEY'));

$account = $courier->getCourierAccount();
echo $account['company']['name'];
```

The company's owner makes the key on the courier website, under **API**. **The key decides everything:** `wsc_test_…` works with practice jobs, `wsc_live_…` with real ones. Going live means changing the key, nothing else. Keep it on your server: never put it in an app or a web page.

| Setting      | Default                    | Meaning                                                                          |
| ------------ | -------------------------- | -------------------------------------------------------------------------------- |
| `apiKey`     | required                   | Your courier key                                                                 |
| `baseUrl`    | `https://api.waysdrop.com` | Another address, for example your own test server                                |
| `timeout`    | `30`                       | How long one try may take, in seconds                                            |
| `maxRetries` | `2`                        | How often a call is sent again, when that is [safe](#retries-and-idempotency)    |
| `http`       | Guzzle                     | Your own Guzzle client, for example for a proxy                                  |

### One rule for every method

A method has the name of the API's operation, and takes: **the ids in the path, then the body or the filters, then options.** So when a guide or an error says "use `getPickupCode`", that is the method. It returns the answer's `data` as an array. Your editor and PHPStan know every field and what it means.

| Work     | Methods                                                                                                                |
| -------- | ---------------------------------------------------------------------------------------------------------------------- |
| Your key | `getCourierAccount`                                                                                                    |
| Jobs     | `listJobRequests`, `acceptJob`, `declineJob`, `assignJob`, `listJobs`, `getJob`                                        |
| Stops    | `startStop`, `arriveAtStop`, `getPickupCode`, `uploadProof`, `completeStop`, `failStop`                                |
| Riders   | `listRiders`, `inviteRider`, `getRider`, `updateRider`, `removeRider`, `sendRiderLocations`                            |
| Vehicles | `listVehicleTypes`, `uploadVehiclePhoto`, `addVehicle`, `listVehicles`, `getVehicle`, `updateVehicle`, `removeVehicle` |
| Practice | `createPracticeJob`, `playPracticeEvent`, `listPracticeEvents`                                                         |

Options are an array, the last argument of every call:

| Option           | Meaning                                                                                               |
| ---------------- | ----------------------------------------------------------------------------------------------------- |
| `timeout`        | Seconds for one try of this call                                                                      |
| `correlationId`  | Your own id for the call                                                                              |
| `shouldStop`     | A function asked before each try, during it and between tries; `true` ends the call with `CallStopped` |
| `idempotencyKey` | Writes only: your own key, see below                                                                  |

With your own `http` client, `shouldStop` is asked before each try and while waiting, not during a try.

### Run a practice job

With a test key you can do the whole flow alone. Nobody is rung and no money moves.

```php
$jobId = $courier->createPracticeJob(['scenario' => 'simple'])['jobId'];

// The request, with the riders who can take it.
$request = $courier->getJob($jobId);
if ($request['object'] !== 'job_request') {
    exit('Already accepted');
}
$riderId = $request['offers'][0]['riderId'];

$courier->acceptJob($jobId, ['riderId' => $riderId]);

// Now it is a job, with addresses, and `nextStopId` to work on.
$job = $courier->getJob($jobId);
if ($job['object'] === 'job' && $job['nextStopId'] !== null) {
    $courier->arriveAtStop($job['nextStopId'], ['riderId' => $riderId, 'location' => $job['practice']['standHere']]);
}
```

[`examples/courier/practice-job.php`](examples/courier/practice-job.php) goes on to the end: the pickup code, every drop-off, and the events your system would get.

### Lists

A list can be read in two ways:

```php
// Every item. The next page is fetched when you get there.
foreach ($courier->listJobs(['state' => 'PAST']) as $job) {
    echo $job['id'], ' ', $job['status'], PHP_EOL;
}

// One page.
['items' => $items, 'page' => $page] = $courier->listJobs(['limit' => 50])->page();
$next = $page['nextCursor']; // null on the last page
```

Nothing is asked until you do one of these, so an error comes from the `foreach` or from `page()`.

### Photos

`file` can be the image's bytes, an open stream (`fopen`), a PSR-7 stream, or `new \SplFileInfo($path)`. JPG, PNG, WebP or AVIF, up to 9 MB.

```php
$proof = $courier->uploadProof([
    'riderId' => $riderId,
    'stopId' => $stopId,
    'kind' => 'PHOTO',
    'file' => new \SplFileInfo('handover.jpg'),
]);
$courier->completeStop($stopId, ['riderId' => $riderId, 'location' => $location, 'code' => $code, 'proofIds' => [$proof['id']]]);
```

A plain text such as `'handover.jpg'` is refused on purpose: a path that comes from someone else could read any file on your server.

### Retries and idempotency

Every write is sent with an `Idempotency-Key`, so Waysdrop never does it twice. The client makes one for each call and uses the same one when it tries again.

| What happened                                                           | Sent again?                                                                      |
| ----------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| No connection, or no answer in time                                     | Yes                                                                              |
| `429`, or `SERVICE_BUSY`                                                | Yes                                                                              |
| `INTERNAL_ERROR`, or a `500`, `502`, `503` or `504` from a proxy        | Yes                                                                              |
| `IDEMPOTENCY_REQUEST_IN_PROGRESS`: the first try is still being handled | Yes                                                                              |
| Anything else                                                           | No. That includes `CODE_UNAVAILABLE`: the receiver has a new code, so ask for it |

The wait is `Retry-After` (or half a second), doubled each time, at most a minute, plus a random part of a second. If `Retry-After` is over a minute, you get the error at once.

To be able to repeat an action after your program restarts, make the key yourself and save it first:

```php
$idempotencyKey = bin2hex(random_bytes(16)); // save it with the action, then:
$courier->acceptJob($jobId, ['riderId' => $riderId], ['idempotencyKey' => $idempotencyKey]);
```

A failed write has the key it used in `$e->idempotencyKey`. When a call still fails after its retries, send the same call with that key later.

`sendRiderLocations` has no key: sending a position twice does no harm. Send `capturedAt`, so a late one is not taken for a new one.

A call that waits for a retry holds your PHP process. Inside a web request, you may want a short `timeout` and `maxRetries: 0`, and do the retrying in a queued job. The client cannot be serialised (it holds your key), so make it inside the job.

### When a call fails

Every failure is a `CourierError`. Switch on `errorCode`, never on the message:

```php
use Waysdrop\Courier\CourierError;

try {
    $courier->completeStop($stopId, ['riderId' => $riderId, 'location' => $location, 'code' => $code]);
} catch (CourierError $e) {
    if ($e->errorCode === 'CODE_INVALID') {
        echo 'Wrong code. Attempts left: ', $e->details['attemptsLeft'];
    } else {
        error_log("{$e->errorCode}: {$e->nextStep} ({$e->correlationId})");
    }
}
```

| Field               | Meaning                                                                               |
| ------------------- | ------------------------------------------------------------------------------------- |
| `errorCode`         | The stable name. `CourierError::CODES` lists them all, with what each means           |
| `getMessage()`      | What went wrong, for people                                                           |
| `nextStep`          | What to do now                                                                        |
| `statusCode`        | The HTTP status. `null` when there was no answer                                      |
| `details`           | More for your code, such as `errors` (each wrong field), `attemptsLeft` or `reason`   |
| `correlationId`     | The id of this call. Log it, and send it to support                                   |
| `retryAfterSeconds` | How long to wait, when Waysdrop said so                                               |
| `idempotencyKey`    | The key of this write, to send the same action again                                  |
| `operation`         | The method you called                                                                 |

Three codes come from the SDK itself: `CONNECTION_FAILED`, `REQUEST_TIMED_OUT` and `UNEXPECTED_RESPONSE` (something else answered, such as a proxy). A mistake in the call, such as an empty id, is an `InvalidArgumentException`, and nothing is sent. An error never contains your key.

**New values can appear.** A newer API can send a state, code or event this version does not know. You get it as it is, so always have a `default`.

**Money** is a text of whole minor units (`"250000"` is 2,500.00 NGN). Don't turn it into a `float`. **Times** are UTC (ISO 8601).

### Courier webhooks

This is plain PHP. In Laravel pass `$request->getContent()` and `$request->header('Waysdrop-Signature')`.

```php
use Waysdrop\Courier\CourierWebhooks;
use Waysdrop\WebhookSignatureException;

try {
    $event = CourierWebhooks::constructCourierEvent(
        file_get_contents('php://input'),
        $_SERVER['HTTP_WAYSDROP_SIGNATURE'] ?? null,
        [
            getenv('WAYSDROP_WEBHOOK_SECRET') ?: null,
            getenv('WAYSDROP_WEBHOOK_SECRET_PREVIOUS') ?: null, // only while you replace the secret
        ],
    );
} catch (WebhookSignatureException $e) {
    http_response_code(400);
    exit;
}

// Save it by $event['id'] (the same event can come twice), answer 2xx within 10 seconds, then do the work.
http_response_code(200);
```

`$event` is one of ten types (`CourierWebhooks::EVENT_TYPES`), `ping` included. Switch on `$event['type']`, and `$event['data']['object']` has that event's fields. Events carry ids and states, never customer details: read the job with `getJob` and work with that. Always pass the raw bytes, not parsed JSON. A message more than 5 minutes old is refused.

The test button on the courier website sends `ping`. It is not about a job, and from a live address its `livemode` is `true`: answer 2xx and do nothing else. A type this version does not know still comes through, so keep a `default`:

```php
switch ($event['type']) {
    case 'job.requested':
        offerToRiders($event['data']['object']['id']); // your own code
        break;
    default: // `ping`, or a type from a newer API: nothing to do
}
```

---

## OAuth (Sign in with Waysdrop)

Namespace `Waysdrop\OAuth`. Client IDs: `wdo_live_<32 hex>` / `wdo_staging_<32 hex>`.

| Method                                             | Description          |
| -------------------------------------------------- | -------------------- |
| `Client::getDiscovery()`                           | OpenID configuration |
| `Client::buildAuthorizeUrl(?scope, ?state, ?pkce)` | Authorization URL    |
| `Client::exchangeCode(code, ?codeVerifier)`        | Code → tokens        |
| `Client::refreshToken(refreshToken)`               | Refresh access token |
| `Client::revokeToken(token)`                       | Revoke token         |
| `Client::getUserInfo(accessToken)`                 | User profile         |

PKCE helpers on `Waysdrop\OAuth\Util`: `generatePkcePair()`, `generateCodeVerifier()`, `generateCodeChallenge()`.

```php
use Waysdrop\OAuth\Client as OAuthClient;
use Waysdrop\OAuth\Util;

$oauth = new OAuthClient(
    clientId: 'wdo_staging_…',
    redirectUri: 'https://example.com/oauth/callback',
    clientSecret: 'wdos_…', // confidential apps only
);
$pkce = Util::generatePkcePair();
$url = $oauth->buildAuthorizeUrl(state: 'csrf', pkce: $pkce);
// Redirect → on callback:
$tokens = $oauth->exchangeCode($code, $pkce['code_verifier']);
$user = $oauth->getUserInfo($tokens['access_token']);
```

OAuth responses are raw JSON. Failures throw `Waysdrop\OAuth\OAuthException`.

See [OAuth docs](https://www.waysdrop.com/doc/get-started/oauth) (for partners: sign in with your Waysdrop account and ask for access).

---

## License

MIT
