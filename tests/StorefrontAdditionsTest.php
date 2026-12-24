<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Client;
use Waysdrop\ErrorCodes;
use Waysdrop\RecipientPhoneRequiredException;
use Waysdrop\Tests\Support\StubServer;
use Waysdrop\WaysdropException;

/** The order list, sign-out, the pickup link and the error fields, against a local stub server. */
final class StorefrontAdditionsTest extends TestCase
{
    private const API_KEY = 'wsp_staging_' . 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const STORE = '0193b2f4-0000-7000-8000-00000000b001';
    private const TOKEN = 'shopper-token-example';
    private const CALL_ID = '0f9a6c1e-7b8d-4c2a-9e51-3d2f1a7b6c90';

    private static function client(StubServer $server): Client
    {
        return new Client(self::API_KEY, $server->baseUrl);
    }

    private static function failure(callable $call): WaysdropException
    {
        try {
            $call();
        } catch (WaysdropException $e) {
            return $e;
        }
        self::fail('expected a WaysdropException');
    }

    public function testOrderListSendsTheFiltersAndNoShopperToken(): void
    {
        $data = [
            'items' => [[
                'orderId' => 'o1', 'status' => 'SOMETHING_NEW', 'payment' => 'PAID', 'checkoutId' => null,
                'paymentReference' => null, 'updatedAt' => '2026-12-10T10:04:00.000Z', 'aNewField' => true,
            ]],
            'page' => ['limit' => 20, 'nextCursor' => 'next_1'],
        ];
        $server = StubServer::replies([StubServer::ok($data)]);
        $orders = self::client($server)->storefront->orders;

        $this->assertSame($data, $orders->list(self::STORE));
        $orders->list(self::STORE, ['updatedSince' => new \DateTimeImmutable('2026-12-10T10:00:00+01:00'), 'limit' => 50]);
        $orders->list(self::STORE, ['updatedSince' => '2026-12-10T10:00:00+01:00', 'cursor' => 'next_1']);

        [$bare, $date, $text] = $server->requests();
        foreach ([$bare, $date, $text] as $request) {
            $this->assertSame('GET', $request['method']);
            $this->assertSame('/api/stores/' . self::STORE . '/orders', $request['path']);
            $this->assertArrayNotHasKey('x-shopper-token', $request['headers']);
            $this->assertSame('', $request['body']);
        }
        $this->assertSame('', $bare['rawQuery']);
        $this->assertSame('limit=50&updatedSince=2026-12-10T09%3A00%3A00.000Z', $date['rawQuery']);
        // A `+` in text arrives as `+`, so it must go out as %2B.
        $this->assertSame('cursor=next_1&updatedSince=2026-12-10T10%3A00%3A00%2B01%3A00', $text['rawQuery']);
    }

    /** @return array<string, array{int, string}> */
    public static function listErrors(): array
    {
        return [
            'bad filter' => [400, 'VALIDATION_FAILED'],
            'bad cursor' => [400, 'INVALID_CURSOR'],
            'not your store' => [404, 'STORE_NOT_FOUND'],
        ];
    }

    #[DataProvider('listErrors')]
    public function testOrderListErrors(int $status, string $code): void
    {
        $server = StubServer::replies([StubServer::error($status, $code)]);
        $e = self::failure(static fn () => self::client($server)->storefront->orders->list(self::STORE));
        $this->assertSame([$status, $code], [$e->statusCode, $e->apiCode()]);
        $this->assertSame(ErrorCodes::STOREFRONT[$code] ?? ErrorCodes::COMMON[$code], $status);
        $this->assertCount(1, $server->requests());
    }

    public function testOrderListRefusesAnUnknownKeyBeforeAnyRequest(): void
    {
        $server = StubServer::replies([StubServer::ok([])]);
        try {
            self::client($server)->storefront->orders->list(self::STORE, ['since' => '2026-12-10T10:00:00Z']);
            $this->fail('an unknown key was accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('unknown query field: since', $e->getMessage());
        }
        $this->assertSame([], $server->requests());
    }

    public function testSignOutSendsTheTokenAndNoBody(): void
    {
        $server = StubServer::replies([StubServer::ok(['signedOut' => true])]);
        $this->assertSame(['signedOut' => true], self::client($server)->storefront->shoppers->signOut(self::STORE, self::TOKEN));

        [$request] = $server->requests();
        $this->assertSame('POST', $request['method']);
        $this->assertSame('/api/stores/' . self::STORE . '/shoppers/sign-out', $request['path']);
        $this->assertSame('', $request['rawQuery']);
        $this->assertSame(self::TOKEN, $request['headers']['x-shopper-token']);
        $this->assertArrayNotHasKey('idempotency-key', $request['headers']);
        $this->assertSame('', $request['body']);
    }

    public function testSignOutWithoutATokenSendsNothing(): void
    {
        $server = StubServer::replies([StubServer::ok(['signedOut' => true])]);
        try {
            self::client($server)->storefront->shoppers->signOut(self::STORE, '');
            $this->fail('an empty token was accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('shopperToken is required: sign the shopper in first', $e->getMessage());
        }
        $this->assertSame([], $server->requests());
    }

    public function testSignOutTellsAnEndedTokenFromABusyServerAndSendsEachOnce(): void
    {
        $server = StubServer::replies([
            StubServer::error(401, 'SHOPPER_TOKEN_INVALID'),
            StubServer::error(503, 'SERVICE_BUSY', ['retryAfterSeconds' => 5], ['Retry-After' => '5']),
        ]);
        $shoppers = self::client($server)->storefront->shoppers;
        $ended = self::failure(static fn () => $shoppers->signOut(self::STORE, self::TOKEN));
        $busy = self::failure(static fn () => $shoppers->signOut(self::STORE, self::TOKEN));

        $this->assertSame([401, 'SHOPPER_TOKEN_INVALID', null], [$ended->statusCode, $ended->apiCode(), $ended->retryAfterSeconds]);
        $this->assertSame([503, 'SERVICE_BUSY', 5], [$busy->statusCode, $busy->apiCode(), $busy->retryAfterSeconds]);
        $this->assertCount(2, $server->requests());
    }

    public function testEveryCommonCodeArrivesWithItsNextStepAndCorrelationId(): void
    {
        $this->assertCount(21, ErrorCodes::COMMON);
        $replies = [];
        foreach (ErrorCodes::COMMON as $code => $status) {
            $replies[] = StubServer::error($status, $code);
        }
        $server = StubServer::replies($replies);
        $client = self::client($server);
        foreach (ErrorCodes::COMMON as $code => $status) {
            $e = self::failure(static fn () => $client->getAccount());
            $this->assertSame(
                [$status, $code, "What to do about {$code}.", self::CALL_ID, []],
                [$e->statusCode, $e->apiCode(), $e->nextStep, $e->correlationId, $e->errors],
            );
        }
    }

    public function testPricingUnavailableKeepsTheStatusOfTheAnswer(): void
    {
        $server = StubServer::replies([StubServer::error(422, 'PRICING_UNAVAILABLE'), StubServer::error(503, 'PRICING_UNAVAILABLE')]);
        $client = self::client($server);
        $route = self::failure(static fn () => $client->quoteMultiStopDelivery(['pickups' => [], 'dropoffs' => []]));
        $later = self::failure(static fn () => $client->storefront->orders->quote(self::STORE, ['items' => []]));

        $this->assertSame([422, 'PRICING_UNAVAILABLE'], [$route->statusCode, $route->apiCode()]);
        $this->assertSame([503, 'PRICING_UNAVAILABLE'], [$later->statusCode, $later->apiCode()]);
        $this->assertSame(422, WaysdropException::MULTI_STOP_ERROR_STATUS['PRICING_UNAVAILABLE']);
        $this->assertSame(503, ErrorCodes::STOREFRONT['PRICING_UNAVAILABLE']);
    }

    public function testTheNewStorefrontCodesHaveTheirStatus(): void
    {
        $expected = [
            400 => ['INVALID_DELIVERY_SLOT', 'INVALID_OPTIONS', 'PROMO_INVALID'],
            403 => ['ACCOUNT_BANNED', 'ACCOUNT_CLOSED', 'ACCOUNT_UNAVAILABLE', 'IDENTITY_BLOCKED'],
            409 => ['FLASH_ENDED', 'FLASH_LIMIT_REACHED', 'FLASH_SOLD_OUT', 'OWN_STORE_PURCHASE', 'PRODUCT_UNAVAILABLE', 'PROMO_CONFLICT', 'STORE_UNAVAILABLE'],
            410 => ['CHECKOUT_SESSION_EXPIRED'],
            422 => [
                'ADDRESS_NOT_FOUND', 'ADDRESS_OUT_OF_SERVICE_AREA', 'CHECKOUT_STORE_LIMIT', 'DELIVERY_UNAVAILABLE', 'PACKAGE_TOO_HEAVY_FOR_TYPE',
                'PHONE_COUNTRY_UNAVAILABLE', 'PICKUP_UNAVAILABLE', 'ROUTE_UNREACHABLE', 'STORE_OUT_OF_RANGE',
            ],
            503 => ['MAPS_UPSTREAM_UNAVAILABLE', 'PRICING_UNAVAILABLE'],
        ];
        foreach ($expected as $status => $codes) {
            foreach ($codes as $code) {
                $this->assertSame($status, ErrorCodes::STOREFRONT[$code] ?? null, $code);
            }
        }
    }

    public function testAnUnknownCodeStillArrives(): void
    {
        $server = StubServer::replies([StubServer::error(418, 'SOMETHING_NEW', ['aNewDetail' => ['n' => 1]])]);
        $e = self::failure(static fn () => self::client($server)->storefront->orders->list(self::STORE));
        $this->assertSame([418, 'SOMETHING_NEW'], [$e->statusCode, $e->apiCode()]);
        $this->assertSame(['n' => 1], $e->details['aNewDetail'] ?? null);
        $this->assertSame('What to do about SOMETHING_NEW.', $e->nextStep);
    }

    public function testA503SaysHowLongToWaitAndAFullOfferLimitDoesNot(): void
    {
        $server = StubServer::replies([
            StubServer::error(503, 'MAINTENANCE', ['retryAfterSeconds' => 300], ['Retry-After' => '300']),
            StubServer::error(429, 'PRICE_OFFER_LIMIT', ['limit' => 'TOO_MANY_LIVE']),
        ]);
        $client = self::client($server);
        $down = self::failure(static fn () => $client->getAccount());
        $full = self::failure(static fn () => $client->storefront->priceOffers->make(self::STORE, ['productId' => 'p', 'quantity' => 1, 'unitPriceMinor' => '1'], self::TOKEN, 'k'));

        $this->assertSame([503, 300], [$down->statusCode, $down->retryAfterSeconds]);
        $this->assertSame([429, null], [$full->statusCode, $full->retryAfterSeconds]);
        $this->assertSame('TOO_MANY_LIVE', $full->details['limit'] ?? null);
    }

    /** @return array<string, array{array<string, mixed>, list<array{field: string, message: string}>}> */
    public static function fieldErrorBodies(): array
    {
        $two = [
            ['field' => 'items.0.quantity', 'message' => 'must be at least 1'],
            ['field' => 'currency', 'message' => 'must be 3 letters'],
        ];
        return [
            'two fields' => [['errors' => $two], $two],
            'absent' => [[], []],
            'null' => [['errors' => null], []],
            'text' => [['errors' => 'items is wrong'], []],
            'bad entries' => [['errors' => ['text', null, ['field' => 'a'], ['field' => 1, 'message' => 'x'], $two[0] + ['more' => 1]]], [$two[0]]],
        ];
    }

    /**
     * @param array<string, mixed> $details
     * @param list<array{field: string, message: string}> $errors
     */
    #[DataProvider('fieldErrorBodies')]
    public function testErrorsIsAlwaysAList(array $details, array $errors): void
    {
        $server = StubServer::replies([StubServer::error(400, 'VALIDATION_FAILED', $details)]);
        $e = self::failure(static fn () => self::client($server)->getAccount());
        $this->assertSame($errors, $e->errors);
    }

    public function testTheCorrelationIdIsTheBodysElseTheHeaders(): void
    {
        $header = ['X-Correlation-Id' => 'from-the-header'];
        $html = ['Content-Type' => 'text/html'] + $header;
        $server = StubServer::replies([
            ['status' => 502, 'headers' => $html, 'body' => '<html>Bad gateway</html>'],
            StubServer::error(404, 'STORE_NOT_FOUND', [], $header),
            ['status' => 404, 'headers' => $header, 'body' => ['statusCode' => 404, 'message' => 'Gone']],
            ['status' => 200, 'headers' => $html + ['Retry-After' => '7'], 'body' => '<html>Sign in to the wifi</html>'],
            ['status' => 302, 'headers' => $header + ['Location' => '/elsewhere'], 'body' => ''],
            ['status' => 500, 'body' => ['statusCode' => 500, 'message' => 'Oops']],
        ]);
        $client = self::client($server);
        $seen = [];
        for ($i = 0; $i < 6; $i++) {
            $e = self::failure(static fn () => $client->getAccount());
            $seen[] = [$e->statusCode, $e->correlationId, $e->retryAfterSeconds, $e->nextStep !== null];
        }
        $this->assertSame([
            [502, 'from-the-header', null, false],
            [404, self::CALL_ID, null, true],
            [404, 'from-the-header', null, false],
            [200, 'from-the-header', 7, false],
            [302, 'from-the-header', null, false],
            [500, null, null, false],
        ], $seen);
    }

    public function testARecipientPhoneErrorHasTheSameFields(): void
    {
        $server = StubServer::replies([StubServer::error(422, 'RECIPIENT_PHONE_REQUIRED', ['field' => 'dropoffs[1].recipient.phone'])]);
        $e = self::failure(static fn () => self::client($server)->createMultiStopDelivery(['quoteId' => 'q', 'payment' => ['method' => 'WALLET']], 'k'));
        $this->assertInstanceOf(RecipientPhoneRequiredException::class, $e);
        $this->assertSame(
            [1, self::CALL_ID, 'What to do about RECIPIENT_PHONE_REQUIRED.'],
            [$e->dropoffIndex, $e->correlationId, $e->nextStep],
        );
    }

    public function testResendCollectionLinkPostsWithNoBodyOrCurrency(): void
    {
        $sent = ['sentTo' => ['SMS', 'SOMETHING_NEW'], 'expiresAt' => '2026-12-24T12:00:00.000Z'];
        $server = StubServer::replies([StubServer::ok($sent)]);
        $client = new Client(self::API_KEY, $server->baseUrl, displayCurrency: 'NGN');
        $this->assertSame($sent, $client->resendCollectionLink('d 1/2'));

        [$request] = $server->requests();
        $this->assertSame('POST', $request['method']);
        $this->assertSame('/api/deliveries/d%201%2F2/collection-link', $request['path']);
        $this->assertSame(['', ''], [$request['rawQuery'], $request['body']]);
    }

    public function testResendCollectionLinkTooSoon(): void
    {
        $server = StubServer::replies([StubServer::error(429, 'COLLECTION_LINK_LIMIT', ['retryAfterSec' => 42])]);
        $e = self::failure(static fn () => self::client($server)->resendCollectionLink('d1'));
        $this->assertSame([429, 'COLLECTION_LINK_LIMIT'], [$e->statusCode, $e->apiCode()]);
        $this->assertSame(ErrorCodes::COLLECTION_LINK['COLLECTION_LINK_LIMIT'], $e->statusCode);
        $this->assertSame(42, $e->details['retryAfterSec'] ?? null);
        $this->assertNull($e->retryAfterSeconds);
        $this->assertCount(1, $server->requests());
    }

    public function testCreateDeliveryRequestAnswersAndItsOwnCodes(): void
    {
        $created = [
            'engine' => 'V2',
            'payment' => ['status' => 'PAID', 'method' => 'WALLET', 'due' => ['amountMinor' => '150000', 'currency' => 'NGN']],
            'quote' => ['total' => null],
        ];
        $replies = [StubServer::ok($created, 201)];
        foreach (ErrorCodes::DELIVERY_REQUEST as $code => $status) {
            $replies[] = StubServer::error($status, $code);
        }
        $server = StubServer::replies($replies);
        $client = self::client($server);
        $this->assertSame($created, $client->createDeliveryRequest(['a' => 1]));
        foreach (['PAYMENT_METHOD_NOT_SUPPORTED', 'DELIVERY_TYPE_NOT_SUPPORTED'] as $code) {
            $e = self::failure(static fn () => $client->createDeliveryRequest(['a' => 1]));
            $this->assertSame([422, $code], [$e->statusCode, $e->apiCode()]);
        }
    }
}
