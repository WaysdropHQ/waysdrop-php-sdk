# waysdrop/sdk (PHP)

Official Waysdrop **Partner API** SDK for PHP 8.1+.

```bash
composer require waysdrop/sdk
```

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

Staging keys (`wsp_staging_`) → `https://staging-api.waysdrop.com`. Live keys → `https://api.waysdrop.com`. Failures throw `Waysdrop\Exception`.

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

| Method                                                  | HTTP                          |
| ------------------------------------------------------- | ----------------------------- |
| `getWallet(?string $currency)`                          | `GET /api/wallet`             |
| `createPaymentCheckout(array $body, ?string $currency)` | `POST /api/payments/checkout` |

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

## License

MIT
