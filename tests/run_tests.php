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
    file_get_contents(__DIR__ . '/fixtures/signature.json'),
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

$sizeErr = new WaysdropException('Package size is no longer accepted', 400, ['code' => 'PACKAGE_SIZE_REMOVED', 'field' => 'size']);
if ($sizeErr->apiCode() !== 'PACKAGE_SIZE_REMOVED' || $err->apiCode() !== null) {
    fwrite(STDERR, "apiCode failed\n");
    exit(1);
}
$types = file_get_contents(__DIR__ . '/../src/ResponseTypes.php');
if (str_contains($types, 'size:') || !str_contains($types, 'weightDetail?: PackageWeightDetail')) {
    fwrite(STDERR, "DeliveryPackage must carry weightDetail and no size\n");
    exit(1);
}

echo "all tests passed\n";
