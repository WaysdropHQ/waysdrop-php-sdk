# waysdrop/sdk

Official Waysdrop Partner API SDK for PHP.

## Install

```bash
composer require waysdrop/sdk
```

## Quickstart

```php
use Waysdrop\Client;

$client = new Client(getenv('WAYSDROP_API_KEY'), displayCurrency: 'NGN');
$account = $client->getAccount();
```

## Webhooks

```php
use Waysdrop\Webhooks;

if (!Webhooks::verifySignature($rawBody, $_SERVER['HTTP_X_WAYSDROP_SIGNATURE'] ?? null, $apiKey)) {
    http_response_code(401);
    exit;
}
$event = Webhooks::parseWebhook($rawBody);
```

## License

MIT
