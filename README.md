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

Failures throw `Waysdrop\Exception`.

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
