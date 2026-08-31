#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/../src/Util.php';
require __DIR__ . '/../src/Webhooks.php';
require __DIR__ . '/../src/WaysdropException.php';

use Waysdrop\Util;
use Waysdrop\Webhooks;
use Waysdrop\WaysdropException;

$fixture = json_decode(
    file_get_contents(dirname(__DIR__, 2) . '/waysdrop-api-spec/fixtures/signature.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);

assert(Util::class !== null);

try {
    Util::validateApiKey('bad');
    fwrite(STDERR, "expected exception\n");
    exit(1);
} catch (InvalidArgumentException) {
}

Util::validateApiKey($fixture['apiKey']);
assert(Util::inferBaseUrl($fixture['apiKey']) === 'https://staging-api.waysdrop.com');
assert(Webhooks::verifySignature($fixture['rawBody'], $fixture['signature'], $fixture['apiKey']));
assert(!Webhooks::verifySignature($fixture['rawBody'], 'bad', $fixture['apiKey']));
$parsed = Webhooks::parseWebhook($fixture['rawBody']);
assert($parsed['event'] === 'p2p.delivery.created');
assert($parsed['data']['trackingId'] === 'P2P-TEST-001');
$err = new WaysdropException('quota', 429, null, ['limit' => 1000]);
assert($err->statusCode === 429);

echo "all tests passed\n";
