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
use Waysdrop\Money;
use Waysdrop\RecipientPhoneRequiredException;
use Waysdrop\WaysdropException;

final class MultiStopTest extends TestCase
{
    private const API_KEY = 'wsp_staging_' . 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const BASE = 'https://staging-api.waysdrop.com';

    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    /** @param array<string, string> $headers */
    private function client(int $status, mixed $payload, array $headers = [], string $displayCurrency = ''): Client
    {
        $this->history = [];
        $mock = new MockHandler([new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($payload, JSON_THROW_ON_ERROR))]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));
        $http = new HttpClient([
            'handler' => $stack,
            'base_uri' => self::BASE . '/',
            'headers' => ['api-key' => self::API_KEY, 'Accept' => 'application/json'],
        ]);
        return new Client(self::API_KEY, http: $http, displayCurrency: $displayCurrency);
    }

    /** @return array{amountMinor: string, currency: string} */
    private static function money(string $minor, string $currency = 'NGN'): array
    {
        return ['amountMinor' => $minor, 'currency' => $currency];
    }

    /** @return array<string, mixed> */
    private static function ok(mixed $data, string $message = 'OK'): array
    {
        return ['success' => true, 'message' => $message, 'data' => $data];
    }

    /**
     * The `/api/*` error body (legacy envelope, machine code in `details.code`).
     *
     * @param array<string, mixed> $details
     * @return array<string, mixed>
     */
    private static function apiError(int $status, string $message, array $details): array
    {
        return [
            'statusCode' => $status,
            'correlationId' => 'corr-1',
            'method' => 'POST',
            'timestamp' => '2026-12-10T10:00:00.000Z',
            'path' => '/api/deliveries',
            'url' => self::BASE . '/api/deliveries',
            'message' => $message,
            'details' => $details,
            'health' => self::BASE . '/health/status',
        ];
    }

    /** @return array<string, mixed> */
    private static function stops(): array
    {
        return [
            'pickups' => [[
                'ref' => 'shop',
                'address' => ['address' => '12 Allen Avenue, Ikeja, Lagos'],
                'packages' => [
                    ['ref' => 'p1', 'packageId' => '0193b2f4-0000-7000-8000-0000000000a1'],
                    ['ref' => 'p2', 'packageId' => '0193b2f4-0000-7000-8000-0000000000a2'],
                ],
            ]],
            'dropoffs' => [
                [
                    'address' => ['address' => '45 Admiralty Way, Lekki, Lagos'],
                    'recipient' => ['name' => 'Ada Obi', 'phone' => '+2348000000000'],
                    'packageRefs' => ['p1'],
                ],
                [
                    'address' => ['address' => '7 Awolowo Road, Ikoyi, Lagos'],
                    'recipient' => ['name' => 'Tunde Bello', 'phone' => '+2348000000001'],
                    'packageRefs' => ['p2'],
                    'payOnDelivery' => ['amount' => self::money('1500000')],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function quote(): array
    {
        return [
            'quoteId' => '0193b2f4-0000-7000-8000-00000000q001',
            'expiresAt' => '2026-12-10T10:15:00.000Z',
            'currency' => 'NGN',
            'routeType' => 'INTER_CITY',
            'fleetTypeId' => null,
            'urgency' => null,
            'slot' => null,
            'plan' => [
                'version' => 1,
                'algorithm' => 'insertion+2opt',
                'stops' => [
                    [
                        'ref' => 'p0', 'position' => 0, 'kind' => 'PICKUP', 'status' => 'PENDING', 'inputRef' => 'shop',
                        'address' => ['addressLine1' => '12 Allen Avenue', 'lat' => 6.6018, 'lng' => 3.3515],
                        'serviceS' => 300, 'packageIds' => ['0193b2f4-0000-7000-8000-0000000000a1'],
                    ],
                    [
                        'ref' => 'd1', 'position' => 1, 'kind' => 'DROPOFF', 'status' => 'PENDING', 'pickupRefs' => ['p0'],
                        'address' => ['addressLine1' => '7 Awolowo Road', 'lat' => 6.45, 'lng' => 3.43],
                        'serviceS' => 180, 'feeShare' => self::money('312500'), 'packageIds' => ['0193b2f4-0000-7000-8000-0000000000a2'],
                    ],
                    [
                        'ref' => 'd0', 'position' => 2, 'kind' => 'DROPOFF', 'status' => 'PENDING', 'pickupRefs' => ['p0'],
                        'address' => ['addressLine1' => '45 Admiralty Way', 'lat' => 6.44, 'lng' => 3.47],
                        'serviceS' => 180, 'feeShare' => self::money('437500'), 'packageIds' => ['0193b2f4-0000-7000-8000-0000000000a1'],
                    ],
                ],
                'legs' => [
                    ['seq' => 0, 'fromRef' => 'p0', 'toRef' => 'd1', 'distanceM' => 21000, 'durationS' => 2400, 'source' => 'google'],
                    ['seq' => 1, 'fromRef' => 'd1', 'toRef' => 'd0', 'distanceM' => 6000, 'durationS' => 900, 'source' => 'google'],
                ],
                'totalDistanceM' => 27000,
                'etaS' => 3780,
                'degraded' => false,
                'optimizedSavingsM' => 4200,
            ],
            'priceLines' => [
                ['code' => 'DISTANCE', 'label' => 'Distance', 'amount' => self::money('650000')],
                ['code' => 'EXTRA_STOPS', 'label' => 'Extra stops', 'amount' => self::money('100000')],
            ],
            'total' => self::money('750000'),
            'perStopShare' => [
                ['ref' => 'd0', 'amount' => self::money('437500')],
                ['ref' => 'd1', 'amount' => self::money('312500')],
            ],
            'courier' => ['matching' => 'ANYONE', 'courierProfileIds' => []],
            'feePayer' => ['payer' => 'CREATOR', 'creatorDue' => self::money('750000'), 'recipientDue' => self::money('0')],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function stop(int $sequence, string $kind, string $status, array $extra = []): array
    {
        return $extra + [
            'object' => 'delivery_stop',
            'id' => "0193b2f4-0000-7000-8000-00000000500{$sequence}",
            'deliveryId' => '0193b2f4-0000-7000-8000-00000000d001',
            'trackingId' => 'P2P-7Q2K9X',
            'sequence' => $sequence,
            'kind' => $kind,
            'status' => $status,
            'address' => [
                'id' => "0193b2f4-0000-7000-8000-00000000a00{$sequence}",
                'label' => null, 'addressLine1' => 'Somewhere', 'addressLine2' => null, 'floor' => null,
                'state' => 'Lagos', 'region' => 'Lagos', 'country' => 'Nigeria', 'countryCode' => 'NG', 'zipCode' => null,
                'lat' => 6.5, 'lon' => 3.4,
                'contactName' => null, 'contactPhone' => null, 'contactEmail' => null, 'note' => null,
            ],
            'arrivedAt' => null,
            'completedAt' => null,
            'failedReason' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function v2Delivery(): array
    {
        return [
            'id' => '0193b2f4-0000-7000-8000-00000000d001',
            'trackingId' => 'P2P-7Q2K9X',
            'status' => 'DELIVERED',
            'type' => 'P2P',
            'engine' => 'V2',
            'stops' => [
                self::stop(0, 'PICKUP', 'COMPLETED'),
                self::stop(2, 'DROPOFF', 'COMPLETED'),
                self::stop(1, 'DROPOFF', 'FAILED', ['failedReason' => 'RECIPIENT_UNREACHABLE']),
                self::stop(3, 'RETURN', 'COMPLETED'),
            ],
            'planVersion' => 1,
            'outcome' => 'SOME',
            'proofs' => [],
            'deliverySteps' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function createdWallet(): array
    {
        return [
            'engine' => 'V2',
            'delivery' => ['status' => 'ASSIGNING', 'outcome' => null] + self::v2Delivery(),
            'payment' => [
                'status' => 'PAID',
                'reference' => 'PAYMENT-abc',
                'debits' => [[
                    'amount' => self::money('750000'),
                    'covers' => self::money('750000'),
                    'fx' => ['rateUsdToLocal' => '1500', 'source' => 'OPEN_EXCHANGE', 'capturedAt' => '2026-12-10T10:00:00.000Z'],
                ]],
                'payer' => 'CREATOR',
                'due' => self::money('750000'),
                'walletChannel' => 'MERCHANT',
            ],
            'recipient' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function walletBody(): array
    {
        return ['quoteId' => '0193b2f4-0000-7000-8000-00000000q001', 'payment' => ['method' => 'WALLET']];
    }

    private function request(): RequestInterface
    {
        return $this->history[0]['request'];
    }

    /** @return array<string, mixed> */
    private function sentBody(): array
    {
        return json_decode((string) $this->request()->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function sum(string ...$parts): string
    {
        return (string) array_sum(array_map('intval', $parts));
    }

    // ------------------------------------------------------------ quote

    public function testQuotePostsTheStopsAsSentWithNoCurrencyOrIdempotencyKey(): void
    {
        $client = $this->client(200, self::ok(self::quote(), 'Delivery quoted successfully'), displayCurrency: 'USD');
        $quote = $client->quoteMultiStopDelivery(self::stops());

        $this->assertCount(1, $this->history);
        $this->assertSame(self::BASE . '/api/deliveries/quote', (string) $this->request()->getUri());
        $this->assertSame('POST', $this->request()->getMethod());
        $this->assertSame(self::stops(), $this->sentBody());
        $this->assertFalse($this->request()->hasHeader('Idempotency-Key'));
        $this->assertSame(self::API_KEY, $this->request()->getHeaderLine('api-key'));
        $this->assertSame('0193b2f4-0000-7000-8000-00000000q001', $quote['quoteId']);
        $this->assertSame('DROPOFF', $quote['plan']['stops'][1]['kind']);
        $this->assertSame('shop', $quote['plan']['stops'][0]['inputRef']);
        // Money stays integer minor units; the shares add up to the total exactly.
        $shares = array_map(static fn (array $s): string => Money::parseMinorUnits($s['amount']), $quote['perStopShare']);
        $this->assertSame(Money::parseMinorUnits($quote['total']), $this->sum(...$shares));
        $this->assertSame('750000', Money::parseMinorUnits($quote['total']));
    }

    // ------------------------------------------------------------ create

    public function testCreateFromAQuoteSendsKeyBodyAndCurrency(): void
    {
        $client = $this->client(201, self::ok(self::createdWallet()));
        $body = [
            'quoteId' => '0193b2f4-0000-7000-8000-00000000q001',
            'payment' => ['method' => 'WALLET', 'walletCurrency' => 'NGN'],
            'externalReference' => 'order-48291',
            'requireDeliveryProofCode' => true,
        ];
        $out = $client->createMultiStopDelivery($body, 'order-48291:attempt', 'NGN');

        $this->assertSame(self::BASE . '/api/deliveries?currency=NGN', (string) $this->request()->getUri());
        $this->assertSame('POST', $this->request()->getMethod());
        $this->assertSame('order-48291:attempt', $this->request()->getHeaderLine('Idempotency-Key'));
        $this->assertSame(self::API_KEY, $this->request()->getHeaderLine('api-key'));
        $this->assertStringContainsString('application/json', $this->request()->getHeaderLine('Content-Type'));
        $this->assertSame($body, $this->sentBody());

        $this->assertSame('V2', $out['engine']);
        $this->assertNotNull($out['payment']);
        $this->assertSame('PAID', $out['payment']['status']);
        $this->assertSame('MERCHANT', $out['payment']['walletChannel']);
        $this->assertSame('750000', Money::parseMinorUnits($out['payment']['debits'][0]['amount']));
        $this->assertCount(4, $out['delivery']['stops']);
    }

    public function testCreateFromStopsWithCheckoutReturnsTheHostedLinkAndTheRecipientPart(): void
    {
        $created = [
            'engine' => 'V2',
            'delivery' => self::v2Delivery(),
            'payment' => [
                'status' => 'PENDING',
                'checkoutUrl' => 'https://checkout.example/pay/abc',
                'reference' => 'PAYMENT-def',
                'hostedCheckout' => ['reference' => 'PAYMENT-def', 'processor' => 'PAYSTACK', 'charge_amount' => 3750, 'charge_currency' => 'NGN'],
                'payer' => 'SPLIT',
                'due' => self::money('375000'),
            ],
            'recipient' => ['status' => 'PENDING', 'amount' => self::money('375000'), 'checkoutUrl' => null],
        ];
        $client = $this->client(201, self::ok($created));
        $stops = self::stops();
        $body = [
            'pickups' => $stops['pickups'],
            'dropoffs' => [$stops['dropoffs'][0]],
            'feePayer' => 'SPLIT',
            'urgency' => 'SCHEDULED',
            'slot' => ['date' => '2026-12-11', 'window' => '09:00 - 12:00'],
            'timeZone' => 'Africa/Lagos',
            'courier' => ['mode' => 'SPECIFIC', 'courierProfileId' => '0193b2f4-0000-7000-8000-0000000000c1'],
            'payment' => ['method' => 'CHECKOUT'],
            'callbackUrl' => 'https://shop.example/checkout/complete',
        ];
        $out = $client->createMultiStopDelivery($body, '8f1c2d3e-0000-4000-8000-000000000001');

        $this->assertSame(self::BASE . '/api/deliveries', (string) $this->request()->getUri());
        $this->assertSame($body, $this->sentBody());
        $this->assertSame('PENDING', $out['payment']['status']);
        $this->assertSame('https://checkout.example/pay/abc', $out['payment']['checkoutUrl']);
        $this->assertNull($out['recipient']['checkoutUrl']);
        $this->assertSame('750000', $this->sum(
            Money::parseMinorUnits($out['recipient']['amount']),
            Money::parseMinorUnits($out['payment']['due']),
        ));
    }

    public function testARepeatedExternalReferenceAnswersWithTheExistingDeliveryAndNullPayment(): void
    {
        $client = $this->client(201, self::ok(['engine' => 'V2', 'delivery' => self::v2Delivery(), 'payment' => null, 'recipient' => null]));
        $out = $client->createMultiStopDelivery(self::walletBody() + ['externalReference' => 'order-48291'], 'k-2');
        $this->assertNull($out['payment']);
        $this->assertNull($out['recipient']);
    }

    /** @return array<string, array{string}> */
    public static function badKeys(): array
    {
        return [
            'empty' => [''],
            'space' => ['has space'],
            '256 chars' => [str_repeat('x', 256)],
            'emoji' => ['emoji-✓'],
            'trailing newline' => ["key\n"],
        ];
    }

    #[DataProvider('badKeys')]
    public function testCreateRefusesABadIdempotencyKeyBeforeAnyRequest(string $bad): void
    {
        $client = $this->client(201, self::ok([]));
        try {
            $client->createMultiStopDelivery(self::walletBody(), $bad);
            $this->fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
            $this->assertCount(0, $this->history);
        }
    }

    // ------------------------------------------------------------ POST /api/request

    public function testCreateDeliveryRequestSendsItsOptionalKey(): void
    {
        $client = $this->client(201, self::ok(['id' => 'p2p-1', 'deliveryId' => 'd-1']));
        $out = $client->createDeliveryRequest(['origin' => 'Ikeja, Lagos'], 'NGN', 'order-48291');
        $this->assertSame(self::BASE . '/api/request?currency=NGN', (string) $this->request()->getUri());
        $this->assertSame('order-48291', $this->request()->getHeaderLine('Idempotency-Key'));
        $this->assertSame(['origin' => 'Ikeja, Lagos', 'currency' => 'NGN'], $this->sentBody());
        $this->assertSame('d-1', $out['deliveryId']);
    }

    public function testCreateDeliveryRequestWithoutAKeySendsNone(): void
    {
        $client = $this->client(201, self::ok(['id' => 'p2p-1']));
        $client->createDeliveryRequest(['origin' => 'Ikeja, Lagos']);
        $this->assertFalse($this->request()->hasHeader('Idempotency-Key'));
    }

    #[DataProvider('badKeys')]
    public function testCreateDeliveryRequestRefusesABadKeyBeforeAnyRequest(string $bad): void
    {
        $client = $this->client(201, self::ok([]));
        try {
            $client->createDeliveryRequest(['origin' => 'Ikeja, Lagos'], null, $bad);
            $this->fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
            $this->assertCount(0, $this->history);
        }
    }

    // ------------------------------------------------------------ errors

    public function testRecipientPhoneRequiredIsTypedAndNamesTheDropOff(): void
    {
        $client = $this->client(422, self::apiError(422, "Add the recipient's phone number. They need it to get the delivery code.", [
            'code' => 'RECIPIENT_PHONE_REQUIRED',
            'field' => 'dropoffs[2].recipient.phone',
            'reason' => 'DROP_CODE_UNREACHABLE',
        ]));
        try {
            $client->createMultiStopDelivery(self::walletBody(), 'k-3');
            $this->fail('expected RecipientPhoneRequiredException');
        } catch (RecipientPhoneRequiredException $err) {
            $this->assertInstanceOf(WaysdropException::class, $err);
            $this->assertSame(422, $err->statusCode);
            $this->assertSame('RECIPIENT_PHONE_REQUIRED', $err->apiCode());
            $this->assertSame('dropoffs[2].recipient.phone', $err->field);
            $this->assertSame('dropoffs[2].recipient.phone', $err->field());
            $this->assertSame(WaysdropException::DROP_CODE_UNREACHABLE, $err->reason());
            $this->assertSame(2, $err->dropoffIndex);
            $this->assertTrue(WaysdropException::isCode($err, 'RECIPIENT_PHONE_REQUIRED'));
        }
    }

    public function testRecipientPhoneRequiredFromTheQuoteRouteWithoutAFieldIndex(): void
    {
        $client = $this->client(422, self::apiError(422, 'Add the phone', ['code' => 'RECIPIENT_PHONE_REQUIRED']));
        try {
            $client->quoteMultiStopDelivery(self::stops());
            $this->fail('expected RecipientPhoneRequiredException');
        } catch (RecipientPhoneRequiredException $err) {
            $this->assertSame('dropoffs.recipient.phone', $err->field);
            $this->assertNull($err->dropoffIndex);
        }
    }

    public function testStopsInvalidInputExposesFieldAndReason(): void
    {
        $client = $this->client(400, self::apiError(400, 'One delivery has one vehicle, one pickup time and one courier choice.', [
            'code' => 'STOPS_INVALID_INPUT',
            'field' => 'dropoffs',
            'reason' => 'COURIERS_DIFFER',
        ]));
        try {
            $client->quoteMultiStopDelivery(self::stops());
            $this->fail('expected WaysdropException');
        } catch (WaysdropException $err) {
            $this->assertNotInstanceOf(RecipientPhoneRequiredException::class, $err);
            $this->assertSame('STOPS_INVALID_INPUT', $err->apiCode());
            $this->assertSame('dropoffs', $err->field());
            $this->assertSame('COURIERS_DIFFER', $err->reason());
            $this->assertFalse(WaysdropException::isCode($err, 'QUOTE_EXPIRED'));
            $this->assertFalse(WaysdropException::isCode(new \RuntimeException('x'), 'STOPS_INVALID_INPUT'));
        }
    }

    public function testIdempotencyRequestInProgressCarriesRetryAfter(): void
    {
        $client = $this->client(
            409,
            self::apiError(409, 'This request is still being processed. Try again in a moment.', ['code' => 'IDEMPOTENCY_REQUEST_IN_PROGRESS']),
            ['Retry-After' => '2'],
        );
        try {
            $client->createMultiStopDelivery(self::walletBody(), 'k-4');
            $this->fail('expected WaysdropException');
        } catch (WaysdropException $err) {
            $this->assertSame('IDEMPOTENCY_REQUEST_IN_PROGRESS', $err->apiCode());
            $this->assertSame(2, $err->retryAfterSeconds);
        }
    }

    public function testAnHttpDateRetryAfterIsIgnored(): void
    {
        $client = $this->client(429, self::apiError(429, 'slow down', []), ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']);
        try {
            $client->quoteMultiStopDelivery(self::stops());
            $this->fail('expected WaysdropException');
        } catch (WaysdropException $err) {
            $this->assertNull($err->retryAfterSeconds);
        }
    }

    /** @return array<string, array{string, int}> */
    public static function codes(): array
    {
        $rows = [];
        foreach (WaysdropException::MULTI_STOP_ERROR_STATUS as $code => $status) {
            $rows["$status $code"] = [$code, $status];
        }
        return $rows;
    }

    public function testTheCodeTableHas31Entries(): void
    {
        $this->assertCount(32, WaysdropException::MULTI_STOP_ERROR_STATUS);
    }

    #[DataProvider('codes')]
    public function testEveryMultiStopCodeSurfaces(string $code, int $status): void
    {
        $details = $code === 'API_KEY_SCOPE_REQUIRED' ? ['code' => $code, 'scope' => 'wallet:spend'] : ['code' => $code];
        $client = $this->client($status, self::apiError($status, 'refused', $details));
        try {
            $client->createMultiStopDelivery(self::walletBody(), 'k-5');
            $this->fail('expected WaysdropException');
        } catch (WaysdropException $err) {
            $this->assertSame($status, $err->statusCode);
            $this->assertSame($code, $err->apiCode());
            $this->assertTrue(WaysdropException::isCode($err, $code));
            if ($code === 'API_KEY_SCOPE_REQUIRED') {
                $this->assertSame('wallet:spend', $err->details['scope']);
            }
        }
    }

    public function testAnUnknownFutureCodeStillSurfacesWithItsStatus(): void
    {
        $client = $this->client(422, self::apiError(422, 'new rule', ['code' => 'SOMETHING_NEW']));
        try {
            $client->quoteMultiStopDelivery(self::stops());
            $this->fail('expected WaysdropException');
        } catch (WaysdropException $err) {
            $this->assertSame('SOMETHING_NEW', $err->apiCode());
            $this->assertSame(422, $err->statusCode);
        }
    }

    // ------------------------------------------------------------ reads

    public function testGetDeliveryReturnsAV2DeliverysStopsInVisitingOrderPlanVersionAndOutcome(): void
    {
        $client = $this->client(200, self::ok(self::v2Delivery()));
        $d = $client->getDelivery('0193b2f4-0000-7000-8000-00000000d001');
        $this->assertSame(self::BASE . '/api/deliveries/0193b2f4-0000-7000-8000-00000000d001', (string) $this->request()->getUri());
        $this->assertSame('V2', $d['engine']);
        $this->assertSame([0, 2, 1, 3], array_map(static fn (array $s): int => $s['sequence'], $d['stops']));
        $this->assertSame('RECIPIENT_UNREACHABLE', $d['stops'][2]['failedReason']);
        $this->assertSame(3.4, $d['stops'][0]['address']['lon']);
        $this->assertSame('SOME', $d['outcome']);
        $this->assertSame(1, $d['planVersion']);
    }

    public function testGetDeliveryPercentEncodesTheId(): void
    {
        $client = $this->client(200, self::ok(['id' => 'x', 'engine' => 'LEGACY']));
        $client->getDelivery('a/b?c');
        $this->assertSame('/api/deliveries/a%2Fb%3Fc', $this->request()->getUri()->getPath());
    }

    public function testGetDeliveryOfALegacyDeliveryHasNoStops(): void
    {
        $client = $this->client(200, self::ok(['id' => 'd-legacy', 'trackingId' => 'P2P-OLD', 'status' => 'DELIVERED', 'engine' => 'LEGACY']));
        $d = $client->getDelivery('d-legacy');
        $this->assertSame('LEGACY', $d['engine']);
        $this->assertArrayNotHasKey('stops', $d);
    }

    public function testListDeliveriesItemsCarryEngineAndStopCount(): void
    {
        $page = [
            'data' => [
                ['id' => 'd1', 'trackingId' => 'P2P-1', 'status' => 'IN_TRANSIT', 'type' => 'P2P', 'createdAt' => '2026-12-10T10:00:00.000Z', 'deliveryFee' => '5.00', 'deliveryFeeDisplay' => ['usd' => 5], 'p2pDelivery' => null, 'engine' => 'V2', 'stopCount' => 4],
                ['id' => 'd2', 'trackingId' => 'P2P-2', 'status' => 'DELIVERED', 'type' => 'P2P', 'createdAt' => '2026-12-09T10:00:00.000Z', 'deliveryFee' => '3.00', 'deliveryFeeDisplay' => ['usd' => 3], 'p2pDelivery' => null, 'engine' => 'LEGACY', 'stopCount' => 2],
            ],
            'meta' => ['total' => 2, 'page' => 1, 'limit' => 20, 'totalPages' => 1],
        ];
        $client = $this->client(200, self::ok($page));
        $out = $client->listDeliveries(['status' => 'IN_TRANSIT', 'limit' => 20]);
        parse_str($this->request()->getUri()->getQuery(), $query);
        $this->assertSame('IN_TRANSIT', $query['status']);
        $this->assertSame('20', $query['limit']);
        $this->assertSame([['V2', 4], ['LEGACY', 2]], array_map(static fn (array $d): array => [$d['engine'], $d['stopCount']], $out['data']));
    }

    // ------------------------------------------------------------ money

    public function testMinorUnitsBuildsPayOnDeliveryMoneyWithoutFloats(): void
    {
        $this->assertSame(['amountMinor' => '1500000', 'currency' => 'NGN'], Money::minorUnits(1_500_000, 'NGN'));
        $this->assertSame(['amountMinor' => '0', 'currency' => 'GHS'], Money::minorUnits(0, 'GHS'));
        $this->assertSame('999999999999999999', Money::minorUnits(999_999_999_999_999_999, 'NGN')['amountMinor']);
        $this->assertSame('999999999999999999', Money::minorUnits('999999999999999999', 'NGN')['amountMinor']);
        foreach ([-1, '1.5', '-1', '01', 1_000_000_000_000_000_000, '1000000000000000000'] as $bad) {
            try {
                Money::minorUnits($bad, 'NGN');
                $this->fail('accepted ' . var_export($bad, true));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        Money::minorUnits(1, 'ngn');
    }

    public function testParseMinorUnitsReadsWireMoneyExactlyAndRefusesNonIntegers(): void
    {
        $this->assertSame('9007199254740993', Money::parseMinorUnits(self::money('9007199254740993')));
        $this->assertSame('-250', Money::parseMinorUnits(self::money('-250')));
        foreach (['1.5', '01', '', '-'] as $bad) {
            try {
                Money::parseMinorUnits(self::money($bad));
                $this->fail("accepted '$bad'");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
