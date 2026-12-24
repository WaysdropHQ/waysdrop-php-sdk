<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Waysdrop\Client;
use Waysdrop\ErrorCodes;
use Waysdrop\Webhooks;
use Waysdrop\WaysdropException;

final class StorefrontTest extends TestCase
{
    private const API_KEY = 'wsp_staging_' . 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const BASE = 'https://staging-api.waysdrop.com';
    private const STORE = '0193b2f4-0000-7000-8000-00000000b001';
    private const BRANCH = '0193b2f4-0000-7000-8000-00000000b002';
    private const ORDER = '0193b2f4-0000-7000-8000-00000000f001';
    private const TOKEN = 'shopper-token-example';

    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    /**
     * A client whose transport answers `$payload` (legacy envelope on 2xx) to up to `$count` calls and records each.
     *
     * @param array<string, string> $headers
     */
    private function client(int $status = 200, mixed $payload = [], array $headers = [], string $displayCurrency = '', int $count = 8): Client
    {
        $this->history = [];
        $body = $status < 300 ? ['success' => true, 'message' => 'OK', 'data' => $payload] : $payload;
        $responses = [];
        for ($i = 0; $i < $count; $i++) {
            $responses[] = new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $http = new HttpClient([
            'handler' => $stack,
            'base_uri' => self::BASE . '/',
            'headers' => ['api-key' => self::API_KEY, 'Accept' => 'application/json'],
        ]);
        return new Client(self::API_KEY, http: $http, displayCurrency: $displayCurrency);
    }

    /** @return array<string, mixed> */
    private static function page(mixed ...$items): array
    {
        return ['items' => $items, 'page' => ['limit' => 20, 'nextCursor' => null]];
    }

    /** @return array{amountMinor: string, currency: string} */
    private static function money(string $minor, string $currency = 'NGN'): array
    {
        return ['amountMinor' => $minor, 'currency' => $currency];
    }

    private function request(int $i): RequestInterface
    {
        return $this->history[$i]['request'];
    }

    /** @return list<string> "METHOD /path?query" of every recorded call */
    private function lines(): array
    {
        return array_map(
            static fn (array $h): string => $h['request']->getMethod() . ' ' . $h['request']->getUri()->getPath()
                . ($h['request']->getUri()->getQuery() !== '' ? '?' . $h['request']->getUri()->getQuery() : ''),
            $this->history,
        );
    }

    /** @return array<string, mixed> */
    private function body(int $i): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) $this->request($i)->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    // 1. Catalogue reads: paths, query, no display currency, no shopper header, no body.
    public function testCatalogueReadsNeverAddTheDisplayCurrency(): void
    {
        $sf = $this->client(200, self::page(), displayCurrency: 'USD')->storefront;
        $sf->catalogue->listStores(['limit' => 5, 'cursor' => 'abc_-1']);
        $sf->catalogue->getStore(self::STORE);
        $sf->catalogue->listBranches(self::STORE);
        $sf->catalogue->listOffers(self::STORE, ['currency' => 'GHS']);
        $sf->stock->list(self::STORE, self::BRANCH, ['limit' => 50]);
        $this->assertSame([
            'GET /api/stores?limit=5&cursor=abc_-1',
            'GET /api/stores/' . self::STORE,
            'GET /api/stores/' . self::STORE . '/branches',
            'GET /api/stores/' . self::STORE . '/offers?currency=GHS',
            'GET /api/stores/' . self::STORE . '/branches/' . self::BRANCH . '/stock?limit=50',
        ], $this->lines());
        foreach ($this->history as $h) {
            $this->assertFalse($h['request']->hasHeader('X-Shopper-Token'));
            $this->assertSame('', (string) $h['request']->getBody());
        }
    }

    // 2. listProducts encoding.
    public function testListProductsEncodesTagsIdsAndUpdatedSince(): void
    {
        $this->client(200, self::page())->storefront->catalogue->listProducts(self::STORE, [
            'q' => 'trail shoe',
            'category' => 'Shoes',
            'tags' => [['key' => 'range', 'value' => 'Active'], ['key' => 'fit', 'value' => 'Wide & long']],
            'ids' => ['0193b2f4-0000-7000-8000-00000000e201', '0193b2f4-0000-7000-8000-00000000e202'],
            'updatedSince' => new \DateTimeImmutable('2026-12-01T01:00:00+01:00'),
            'currency' => 'NGN',
            'limit' => 10,
        ]);
        $uri = $this->request(0)->getUri();
        $this->assertSame('/api/stores/' . self::STORE . '/products', $uri->getPath());
        $this->assertSame(
            'limit=10&q=trail%20shoe&category=Shoes&tag=range%3DActive&tag=fit%3DWide%20%26%20long'
            . '&ids=0193b2f4-0000-7000-8000-00000000e201%2C0193b2f4-0000-7000-8000-00000000e202'
            . '&updatedSince=2026-12-01T00%3A00%3A00.000Z&currency=NGN',
            $uri->getQuery(),
        );
        parse_str($uri->getQuery(), $parsed);
        $this->assertSame('2026-12-01T00:00:00.000Z', $parsed['updatedSince']);
    }

    public function testListProductsLeavesOutWhatIsUnsetAndRefusesUnknownKeys(): void
    {
        $sf = $this->client(200, self::page(), displayCurrency: 'USD')->storefront;
        $sf->catalogue->listProducts(self::STORE, ['ids' => [], 'tags' => []]);
        $sf->catalogue->listProducts(self::STORE, ['updatedSince' => '2026-12-01T00:00:00Z']);
        $this->assertSame([
            'GET /api/stores/' . self::STORE . '/products',
            'GET /api/stores/' . self::STORE . '/products?updatedSince=2026-12-01T00%3A00%3A00Z',
        ], $this->lines());
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown query field: displayCurrency');
        $sf->catalogue->listProducts(self::STORE, ['displayCurrency' => 'USD']);
    }

    // 3. getProduct escapes idOrSlug.
    public function testGetProductEscapesTheIdOrSlug(): void
    {
        $this->client(200, [])->storefront->catalogue->getProduct(self::STORE, 'trail shoe/2', 'NGN');
        $uri = $this->request(0)->getUri();
        $this->assertSame('/api/stores/' . self::STORE . '/products/trail%20shoe%2F2', $uri->getPath());
        $this->assertSame('currency=NGN', $uri->getQuery());
    }

    // 4. stock.set.
    public function testStockSetSendsPutItemsWithTheKeyAndReturnsTheRowResults(): void
    {
        $result = [
            'updated' => 1, 'unchanged' => 0, 'conflicts' => 1, 'failed' => 0,
            'items' => [
                ['index' => 0, 'status' => 'UPDATED', 'available' => 7, 'error' => null],
                ['index' => 1, 'status' => 'CONFLICT', 'available' => 2, 'error' => ['code' => 'STOCK_CHANGED', 'message' => 'The count changed.']],
            ],
        ];
        $rows = [
            ['sku' => 'BX-M-BLK', 'available' => 7, 'expected' => 5],
            ['variantId' => '0193b2f4-0000-7000-8000-00000000e301', 'available' => 4, 'expected' => 3],
        ];
        $out = $this->client(200, $result, displayCurrency: 'USD')->storefront->stock->set(self::STORE, self::BRANCH, $rows, 'stock-2026-12-21T10:00');
        $this->assertSame($result, $out);
        $req = $this->request(0);
        $this->assertSame('PUT', $req->getMethod());
        $this->assertSame('/api/stores/' . self::STORE . '/branches/' . self::BRANCH . '/stock', $req->getUri()->getPath());
        $this->assertSame('', $req->getUri()->getQuery());
        $this->assertSame('stock-2026-12-21T10:00', $req->getHeaderLine('Idempotency-Key'));
        $this->assertSame(['items' => $rows], $this->body(0));
    }

    // 5. syncProducts.
    public function testSyncProductsPostsTheBodyWithTheKey(): void
    {
        $body = ['products' => [['sku' => 'BX-M-BLK', 'name' => 'Trail shoe', 'price' => self::money('2500000')]]];
        $this->client(200, ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'failed' => 0, 'items' => []])
            ->storefront->catalogue->syncProducts(self::STORE, $body, 'sync-1');
        $req = $this->request(0);
        $this->assertSame('POST', $req->getMethod());
        $this->assertSame('/api/stores/' . self::STORE . '/products/sync', $req->getUri()->getPath());
        $this->assertSame('sync-1', $req->getHeaderLine('Idempotency-Key'));
        $this->assertSame($body, $this->body(0));
    }

    /** @return array<string, array{string}> */
    public static function badKeys(): array
    {
        return ['empty' => [''], 'space' => ['has space'], '256 chars' => [str_repeat('x', 256)], 'accent' => ['é'], 'newline' => ["key\n"]];
    }

    // 6. A malformed key fails before any request, on all four writes.
    #[DataProvider('badKeys')]
    public function testABadIdempotencyKeySendsNothing(string $key): void
    {
        $sf = $this->client()->storefront;
        $calls = [
            fn () => $sf->stock->set(self::STORE, self::BRANCH, [['sku' => 'A', 'available' => 1]], $key),
            fn () => $sf->orders->create(self::STORE, [], self::TOKEN, $key),
            fn () => $sf->returns->book(self::STORE, self::ORDER, [], self::TOKEN, $key),
            fn () => $sf->catalogue->syncProducts(self::STORE, ['products' => []], $key),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('a bad key was accepted');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('idempotencyKey', $e->getMessage());
            }
        }
        $this->assertSame([], $this->history);
    }

    // 7. Sign-in: send code, verify, then me with the token header, and the token is not in the URL.
    public function testShopperSignInThenMeWithTheTokenHeader(): void
    {
        $sf = $this->client(200, [])->storefront;
        $sf->shoppers->sendCode(self::STORE, ['phone' => '+2348000000000', 'shopperIp' => '203.0.113.7']);
        $sf->shoppers->verify(self::STORE, ['phone' => '+2348000000000', 'loginId' => 'login-1', 'code' => '123456']);
        $sf->shoppers->me(self::STORE, self::TOKEN, ['limit' => 5]);
        $this->assertSame([
            'POST /api/stores/' . self::STORE . '/shoppers/login-code',
            'POST /api/stores/' . self::STORE . '/shoppers/verify',
            'GET /api/stores/' . self::STORE . '/shoppers/me?limit=5',
        ], $this->lines());
        $this->assertSame(['phone' => '+2348000000000', 'shopperIp' => '203.0.113.7'], $this->body(0));
        $this->assertFalse($this->request(0)->hasHeader('X-Shopper-Token'));
        $this->assertSame(self::TOKEN, $this->request(2)->getHeaderLine('X-Shopper-Token'));
        $this->assertStringNotContainsString(self::TOKEN, (string) $this->request(2)->getUri());
    }

    // 8. A required token that is empty fails with zero requests.
    public function testRoutesThatNeedAShopperRejectWithoutATokenBeforeAnyRequest(): void
    {
        $sf = $this->client()->storefront;
        $calls = [
            fn () => $sf->shoppers->me(self::STORE, ''),
            fn () => $sf->orders->create(self::STORE, [], '', 'k1'),
            fn () => $sf->returns->get(self::STORE, self::ORDER, ''),
            fn () => $sf->returns->quote(self::STORE, self::ORDER, [], ''),
            fn () => $sf->returns->book(self::STORE, self::ORDER, [], '', 'k1'),
            fn () => $sf->orders->quote(self::STORE, [], ''),
            fn () => $sf->orders->get(self::STORE, self::ORDER, ''),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('an empty token was accepted');
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('shopperToken is required: sign the shopper in first', $e->getMessage());
            }
        }
        $this->assertSame([], $this->history);
    }

    public function testAnOmittedTokenIsATypeError(): void
    {
        $sf = $this->client()->storefront;
        $this->expectException(\ArgumentCountError::class);
        $sf->shoppers->me(self::STORE); // @phpstan-ignore-line argument.count
    }

    // 9. orders.quote and orders.get send the header only when given.
    public function testQuoteAndOrderReadsTakeTheTokenOnlyWhenGiven(): void
    {
        $sf = $this->client(200, [])->storefront;
        $bag = ['items' => [['variantId' => 'v1', 'quantity' => 2]], 'delivery' => ['method' => 'PICKUP']];
        $sf->orders->quote(self::STORE, $bag);
        $sf->orders->quote(self::STORE, $bag, self::TOKEN);
        $sf->orders->get(self::STORE, self::ORDER);
        $sf->orders->get(self::STORE, self::ORDER, self::TOKEN);
        $this->assertSame(
            ['', self::TOKEN, '', self::TOKEN],
            array_map(static fn (array $h): string => $h['request']->getHeaderLine('X-Shopper-Token'), $this->history),
        );
        $this->assertSame('/api/stores/' . self::STORE . '/quote', $this->request(0)->getUri()->getPath());
        $this->assertSame('/api/stores/' . self::STORE . '/orders/' . self::ORDER, $this->request(2)->getUri()->getPath());
        $this->assertSame($bag, $this->body(0));
    }

    // 10. orders.create sends both headers and the body as given.
    public function testOrdersCreateSendsBothHeadersAndTheBody(): void
    {
        $placed = [
            'orders' => [], 'total' => self::money('2650000'), 'dueNow' => self::money('2650000'), 'dueOnDelivery' => self::money('0'),
            'paymentUrl' => 'https://pay.example/checkout/abc', 'cancelUrlUsed' => true, 'payBefore' => '2026-12-21T10:30:00.000Z',
        ];
        $body = [
            'items' => [['variantId' => 'v1', 'quantity' => 1]],
            'delivery' => ['method' => 'DELIVERY', 'address' => ['address' => '1 Example Road'], 'speed' => 'STANDARD'],
            'expectedTotalMinor' => '2650000',
            'currency' => 'NGN',
            'returnUrl' => 'https://shop.example/thanks',
            'cancelUrl' => 'https://shop.example/bag',
        ];
        $out = $this->client(201, $placed)->storefront->orders->create(self::STORE, $body, self::TOKEN, 'checkout-7f3a');
        $this->assertSame($placed, $out);
        $req = $this->request(0);
        $this->assertSame('POST', $req->getMethod());
        $this->assertSame('/api/stores/' . self::STORE . '/orders', $req->getUri()->getPath());
        $this->assertSame(self::TOKEN, $req->getHeaderLine('X-Shopper-Token'));
        $this->assertSame('checkout-7f3a', $req->getHeaderLine('Idempotency-Key'));
        $this->assertSame($body, $this->body(0));
    }

    // 11. Returns: the three paths and headers.
    public function testReturnsStatusQuoteAndBookPaths(): void
    {
        $sf = $this->client(200, [])->storefront;
        $sf->returns->get(self::STORE, self::ORDER, self::TOKEN);
        $sf->returns->quote(self::STORE, self::ORDER, ['items' => [['orderItemId' => 'i1', 'quantity' => 1]], 'reason' => 'DAMAGED'], self::TOKEN);
        $sf->returns->book(self::STORE, self::ORDER, ['quoteId' => 'q1', 'reason' => 'DAMAGED'], self::TOKEN, 'return-q1');
        $this->assertSame([
            'GET /api/stores/' . self::STORE . '/orders/' . self::ORDER . '/return',
            'POST /api/stores/' . self::STORE . '/orders/' . self::ORDER . '/return/quote',
            'POST /api/stores/' . self::STORE . '/orders/' . self::ORDER . '/return',
        ], $this->lines());
        $this->assertSame('return-q1', $this->request(2)->getHeaderLine('Idempotency-Key'));
        $this->assertFalse($this->request(0)->hasHeader('Idempotency-Key'));
        foreach ($this->history as $h) {
            $this->assertSame(self::TOKEN, $h['request']->getHeaderLine('X-Shopper-Token'));
        }
    }

    // Price offers: paths, headers and bodies; nothing is sent without a token or a key.
    public function testPriceOffersPathsHeadersAndBodies(): void
    {
        $po = $this->client(200, [], displayCurrency: 'USD')->storefront->priceOffers;
        $po->bounds(self::STORE, ['variantId' => 'v1', 'quantity' => 2], self::TOKEN);
        $po->list(self::STORE, self::TOKEN, ['limit' => 5]);
        $po->get(self::STORE, 'o1', self::TOKEN);
        $offer = ['variantId' => 'v1', 'quantity' => 2, 'unitPriceMinor' => '900000'];
        $po->make(self::STORE, $offer, self::TOKEN, 'offer-1');
        $po->accept(self::STORE, 'o1', self::TOKEN, 'offer-1');
        $po->counter(self::STORE, 'o1', '950000', self::TOKEN, 'offer-1');
        $po->decline(self::STORE, 'o1', self::TOKEN, 'offer-1');
        $po->withdraw(self::STORE, 'o1', self::TOKEN, 'offer-1');
        $at = '/api/stores/' . self::STORE . '/price-offers';
        $this->assertSame([
            "GET $at/bounds?variantId=v1&quantity=2",
            "GET $at?limit=5",
            "GET $at/o1",
            "POST $at",
            "POST $at/o1/accept",
            "POST $at/o1/counter",
            "POST $at/o1/decline",
            "POST $at/o1/withdraw",
        ], $this->lines());
        foreach ($this->history as $i => $h) {
            $this->assertSame(self::TOKEN, $h['request']->getHeaderLine('X-Shopper-Token'));
            $this->assertSame($i < 3 ? '' : 'offer-1', $h['request']->getHeaderLine('Idempotency-Key'));
        }
        $this->assertSame($offer, $this->body(3));
        $this->assertSame(['unitPriceMinor' => '950000'], $this->body(5));
        // The server refuses a decline without a JSON object, so an empty one is still sent as `{}`.
        $this->assertSame('{}', (string) $this->request(6)->getBody());
    }

    public function testPriceOffersNeedATokenAndAKey(): void
    {
        $po = $this->client()->storefront->priceOffers;
        foreach ([
            static fn () => $po->get(self::STORE, 'o1', ''),
            static fn () => $po->accept(self::STORE, 'o1', self::TOKEN, 'bad key'),
        ] as $call) {
            try {
                $call();
                $this->fail('expected InvalidArgumentException');
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertCount(0, $this->history);
    }

    // 12. Errors: details.code, extras and Retry-After come through.
    public function testErrorsCarryTheCodeExtrasAndRetryAfter(): void
    {
        $path = '/api/stores/' . self::STORE . '/orders';
        $error = static fn (int $status, string $message, array $details): array => [
            'statusCode' => $status, 'correlationId' => 'corr-1', 'method' => 'POST',
            'timestamp' => '2026-12-21T10:00:00.000Z', 'path' => $path, 'message' => $message, 'details' => $details,
        ];
        try {
            $this->client(409, $error(409, 'The total changed.', ['code' => 'TOTAL_CHANGED', 'total' => self::money('2700000')]))
                ->storefront->orders->create(self::STORE, [], self::TOKEN, 'k');
            $this->fail('expected WaysdropException');
        } catch (WaysdropException $e) {
            $this->assertTrue(WaysdropException::isCode($e, 'TOTAL_CHANGED'));
            $this->assertSame(409, $e->statusCode);
            $this->assertSame(self::money('2700000'), $e->details['total'] ?? null);
            $this->assertSame($path, $e->path);
        }
        try {
            $this->client(429, $error(429, 'Too many codes.', ['code' => 'LOGIN_RATE_LIMITED']), ['Retry-After' => '60'])
                ->storefront->shoppers->sendCode(self::STORE, ['email' => 'shopper@example.com']);
            $this->fail('expected WaysdropException');
        } catch (WaysdropException $e) {
            $this->assertSame('LOGIN_RATE_LIMITED', $e->apiCode());
            $this->assertSame(60, $e->retryAfterSeconds);
        }
    }

    // 13. ErrorCodes::STOREFRONT agrees with MULTI_STOP_ERROR_STATUS on shared codes.
    public function testStorefrontErrorStatusAgreesWithMultiStop(): void
    {
        $this->assertCount(71, ErrorCodes::STOREFRONT);
        foreach (ErrorCodes::STOREFRONT as $code => $status) {
            $this->assertGreaterThanOrEqual(400, $status, $code);
            $this->assertLessThan(600, $status, $code);
            // The one code with another status per family: 503 here, 422 on deliveries.
            if ($code !== 'PRICING_UNAVAILABLE' && array_key_exists($code, WaysdropException::MULTI_STOP_ERROR_STATUS)) {
                $this->assertSame(WaysdropException::MULTI_STOP_ERROR_STATUS[$code], $status, $code);
            }
        }
        $this->assertSame(401, ErrorCodes::STOREFRONT['SHOPPER_TOKEN_INVALID']);
        $this->assertSame(403, ErrorCodes::STOREFRONT['STORE_NOT_TRADING']);
        $this->assertSame(503, ErrorCodes::STOREFRONT['PAYMENT_START_FAILED']);
        // Checkout confirm and buy-now session create answer 409, not 422.
        $this->assertSame(409, ErrorCodes::STOREFRONT['INSUFFICIENT_STOCK']);
    }

    /** @return array<string, array{string}> */
    public static function eventTypes(): array
    {
        return array_combine(Webhooks::STOREFRONT_EVENT_TYPES, array_map(static fn (string $t): array => [$t], Webhooks::STOREFRONT_EVENT_TYPES));
    }

    // 14. Webhooks: the six fixtures parse into the typed event; the type check accepts each and refuses the rest.
    #[DataProvider('eventTypes')]
    public function testWebhookFixturesAreStorefrontEvents(string $type): void
    {
        $this->assertSame(
            ['product.updated', 'product.deleted', 'inventory.updated', 'offer.updated', 'store.updated', 'price_offer.updated'],
            Webhooks::STOREFRONT_EVENT_TYPES,
        );
        /** @var array<string, mixed> $event */
        $event = json_decode((string) file_get_contents(__DIR__ . '/fixtures/webhooks/v2/' . $type . '.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue(Webhooks::isStorefrontWebhookEvent($event));
        $this->assertTrue(Webhooks::isStorefrontWebhookEvent($event, $type));
        $this->assertSame($type, $event['type']);
        $this->assertSame(explode('.', $type)[0], $event['data']['object']['object']);
        $others = array_values(array_diff(Webhooks::STOREFRONT_EVENT_TYPES, [$type]));
        $this->assertFalse(Webhooks::isStorefrontWebhookEvent($event, $others[0]));
    }

    public function testWebhookTypeCheckRefusesWhatIsNotAStorefrontEvent(): void
    {
        $this->assertFalse(Webhooks::isStorefrontWebhookEvent(['type' => 'order.created']));
        $this->assertFalse(Webhooks::isStorefrontWebhookEvent(null));
        $this->assertFalse(Webhooks::isStorefrontWebhookEvent('store.updated'));
        $this->assertFalse(Webhooks::isStorefrontWebhookEvent([]));
        $this->assertFalse(Webhooks::isStorefrontWebhookEvent(['type' => 7]));
        /** @var array<string, mixed> $inventory */
        $inventory = json_decode((string) file_get_contents(__DIR__ . '/fixtures/webhooks/v2/inventory.updated.json'), true, 512, JSON_THROW_ON_ERROR);
        $object = $inventory['data']['object'];
        $this->assertSame($object['branchId'] . ':' . $object['variantId'], $object['id']);
    }
}
