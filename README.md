# waysdrop/sdk (PHP)

Official Waysdrop SDK for PHP 8.1+.

Partner API (`/api/*`), webhook helpers, and **OAuth** (Sign in with Waysdrop) in namespace `Waysdrop\OAuth`.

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
    correlationId: 'req-123',
);

$account = $client->getAccount();
```

Failures throw `Waysdrop\WaysdropException` (`statusCode`, `details`, `quota`, `path`, `retryAfterSeconds`, `apiCode()`, `field()`, `reason()`). A 422 `RECIPIENT_PHONE_REQUIRED` throws the subclass `Waysdrop\RecipientPhoneRequiredException`.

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
        error_log("{$e->statusCode} {$e->apiCode()} {$e->field()} {$e->reason()} {$e->getMessage()}");
    }
}
```

`apiCode()` is `details.code` (`WaysdropException::MULTI_STOP_ERROR_STATUS` lists the multi-stop codes with their status), `field()` and `reason()` are `details.field` and `details.reason`, and `retryAfterSeconds` comes from `Retry-After`. New codes can appear: fall back on `statusCode`.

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
| `createDeliveryRequest(array $body, ?string $currency)` | `POST /api/request`            |
| `cancelDeliveryRequest(string $deliveryId)`             | `POST /api/request/:id/cancel` |
| `listDeliveries(array $params = [])`                    | `GET /api/deliveries`          |
| `getDelivery(string $deliveryId, ?string $currency)`    | `GET /api/deliveries/:id`      |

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

---

## Types

Response shapes are documented as PHPStan aliases in `Waysdrop\Types\ResponseTypes` and referenced on each client method.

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

See [OAuth docs](https://docs.waysdrop.com/get-started/oauth).

---

## License

MIT
