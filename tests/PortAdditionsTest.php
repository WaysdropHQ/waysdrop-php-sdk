<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Client;
use Waysdrop\ErrorCodes;
use Waysdrop\Tests\Support\StubServer;
use Waysdrop\WaysdropException;

/** A reused idempotency key, `condition`, `credit`, and the new error codes. */
final class PortAdditionsTest extends TestCase
{
    private const API_KEY = 'wsp_staging_' . 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const STORE = '0193b2f4-0000-7000-8000-00000000b001';

    private static function client(StubServer $server): Client
    {
        return new Client(self::API_KEY, $server->baseUrl);
    }

    public function testAReusedIdempotencyKeyIsA409SentOnce(): void
    {
        $server = StubServer::replies([StubServer::error(409, 'IDEMPOTENCY_KEY_REUSED')]);
        try {
            self::client($server)->createDeliveryRequest(['packagesId' => []], idempotencyKey: 'k-1');
            $this->fail('expected a WaysdropException');
        } catch (WaysdropException $e) {
            $this->assertSame([409, 'IDEMPOTENCY_KEY_REUSED'], [$e->statusCode, $e->apiCode()]);
        }
        $this->assertCount(1, $server->requests());
    }

    /** @return array<string, array{array<string, string|null>}> */
    public static function conditions(): array
    {
        return ['new' => [['condition' => 'NEW']], 'used' => [['condition' => 'USED']], 'null' => [['condition' => null]], 'left out' => [[]]];
    }

    /** @param array<string, string|null> $fields */
    #[DataProvider('conditions')]
    public function testAProductsConditionIsReadAndSentAsGiven(array $fields): void
    {
        $product = ['id' => 'p1'] + $fields;
        $server = StubServer::replies([StubServer::ok($product), StubServer::ok(['items' => []])]);
        $catalogue = self::client($server)->storefront->catalogue;

        $this->assertSame($product, $catalogue->getProduct(self::STORE, 'shoes'));
        $catalogue->syncProducts(self::STORE, ['products' => [['sku' => 'BX-1'] + $fields]], 'k-2');
        $this->assertSame(['products' => [['sku' => 'BX-1'] + $fields]], json_decode($server->requests()[1]['body'], true));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function credits(): array
    {
        return ['value' => [['reference' => 'r', 'credit' => ['minor' => '1000000', 'currency' => 'NGN']]], 'null' => [['reference' => 'r', 'credit' => null]], 'missing' => [['reference' => 'r']]];
    }

    /** @param array<string, mixed> $answer */
    #[DataProvider('credits')]
    public function testTheCheckoutsCreditIsRead(array $answer): void
    {
        $server = StubServer::replies([StubServer::ok($answer)]);

        $this->assertSame($answer, self::client($server)->createPaymentCheckout(['amount' => 10000]));
    }

    public function testTheNewCodesHaveTheirStatuses(): void
    {
        $this->assertSame(403, ErrorCodes::COMMON['API_KEY_STORE_SUSPENDED']);
        $this->assertSame(422, WaysdropException::MULTI_STOP_ERROR_STATUS['CURRENCY_UNAVAILABLE']);
        $this->assertSame(422, WaysdropException::MULTI_STOP_ERROR_STATUS['PAYMENT_UNAVAILABLE']);
        $this->assertSame(['PAYMENT_UNAVAILABLE' => 422, 'TOP_UP_OVER_MAXIMUM' => 422], ErrorCodes::PAYMENT);
        $this->assertSame(['DELIVERY_NOT_CANCELLABLE' => 409], ErrorCodes::CANCEL_DELIVERY);
    }
}
