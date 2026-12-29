<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Client;
use Waysdrop\ErrorCodes;
use Waysdrop\Tests\Support\StubServer;
use Waysdrop\WaysdropException;

/** `$client->webhooks`: what each call sends, and what an error says. */
final class WebhookEndpointsTest extends TestCase
{
    private const API_KEY = 'wsp_staging_' . 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const ID = '0193b2f4-0000-7000-8000-00000000a001';
    private const E = '/v2/webhooks/endpoints';
    private const D = '/v2/webhooks/deliveries';
    private const BODY = ['url' => 'https://shop.example/hook', 'enabledEvents' => ['*']];

    private static function client(StubServer $server): Client
    {
        // The display currency belongs to other calls: it must not show up here.
        return new Client(self::API_KEY, $server->baseUrl, displayCurrency: 'NGN');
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

    /**
     * An error body as `/v2/*` sends it: the wrong fields are beside `details`.
     *
     * @param array<string, mixed> $details
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function problem(int $status, string $code, array $details = [], array $extra = []): array
    {
        return ['status' => $status, 'body' => [
            'type' => 'about:blank',
            'title' => 'Title',
            'status' => $status,
            'detail' => "Words about {$code}.",
            'code' => $code,
            'statusCode' => $status,
            'message' => "Words about {$code}.",
            'correlationId' => 'call-1',
            'details' => ['code' => $code] + $details,
        ] + $extra];
    }

    /**
     * name, arguments, method, path, exact body (`''` for none).
     *
     * @return array<string, array{string, list<mixed>, string, string, string}>
     */
    public static function calls(): array
    {
        $one = self::E . '/' . self::ID;
        $delivery = self::D . '/' . self::ID;
        $create = '{"url":"https:\/\/shop.example\/hook","enabledEvents":["*"]}';
        return [
            'listEventTypes' => ['listEventTypes', [], 'GET', '/v2/webhooks/event-types', ''],
            'createEndpoint' => ['createEndpoint', [self::BODY], 'POST', self::E, $create],
            'listEndpoints' => ['listEndpoints', [], 'GET', self::E, ''],
            'getEndpoint' => ['getEndpoint', [self::ID], 'GET', $one, ''],
            'updateEndpoint' => ['updateEndpoint', [self::ID, ['status' => 'disabled']], 'PATCH', $one, '{"status":"disabled"}'],
            'updateEndpoint with nothing' => ['updateEndpoint', [self::ID, []], 'PATCH', $one, '{}'],
            'deleteEndpoint' => ['deleteEndpoint', [self::ID], 'DELETE', $one, ''],
            'rotateSecret' => ['rotateSecret', [self::ID], 'POST', "{$one}/secret/rotate", '{}'],
            'rotateSecret at once' => ['rotateSecret', [self::ID, 0], 'POST', "{$one}/secret/rotate", '{"expiresInSeconds":0}'],
            'ping' => ['ping', [self::ID], 'POST', "{$one}/ping", ''],
            'listDeliveries' => ['listDeliveries', [self::ID], 'GET', "{$one}/deliveries", ''],
            'replay' => ['replay', [self::ID, ['from' => 'a', 'to' => 'b']], 'POST', "{$one}/replay", '{"from":"a","to":"b"}'],
            'getDelivery' => ['getDelivery', [self::ID], 'GET', $delivery, ''],
            'resendDelivery' => ['resendDelivery', [self::ID], 'POST', "{$delivery}/resend", ''],
        ];
    }

    /** @param list<mixed> $args */
    #[DataProvider('calls')]
    public function testEachCallSendsItsMethodPathAndBodyAndGivesBackData(string $name, array $args, string $method, string $path, string $body): void
    {
        $server = StubServer::replies([StubServer::ok(['any' => 'answer'])]);

        $this->assertSame(['any' => 'answer'], self::client($server)->webhooks->{$name}(...$args));

        [$sent] = $server->requests();
        $this->assertSame([$method, $path, '', $body], [$sent['method'], $sent['path'], $sent['rawQuery'], $sent['body']]);
        $this->assertSame(self::API_KEY, $sent['headers']['api-key']);
        $this->assertArrayNotHasKey('idempotency-key', $sent['headers']);
    }

    public function testARemovedDescriptionIsSentAsNullAndALeftOutOneIsNot(): void
    {
        $server = StubServer::replies([StubServer::ok([])]);
        $webhooks = self::client($server)->webhooks;
        $webhooks->updateEndpoint(self::ID, ['description' => null]);
        $webhooks->updateEndpoint(self::ID, []);

        $this->assertSame(['{"description":null}', '{}'], array_column($server->requests(), 'body'));
    }

    public function testListDeliveriesSendsOnlyTheFiltersItWasGiven(): void
    {
        $server = StubServer::replies([StubServer::ok([])]);
        $webhooks = self::client($server)->webhooks;
        $webhooks->listDeliveries(self::ID, ['limit' => 50, 'cursor' => 'a+/=', 'status' => 'failed', 'eventType' => 'delivery.collected']);
        $webhooks->listDeliveries(self::ID, ['status' => 'failed']);

        $this->assertSame([
            [['limit', '50'], ['cursor', 'a+/='], ['status', 'failed'], ['eventType', 'delivery.collected']],
            [['status', 'failed']],
        ], array_column($server->requests(), 'query'));
    }

    public function testReplayTakesDatesAndTextsAndNextFromGoesBackAsItCame(): void
    {
        $nextFrom = '2026-12-20T10:00:00.123Z';
        $server = StubServer::replies([
            StubServer::ok(['queued' => 500, 'nextFrom' => $nextFrom]),
            StubServer::ok(['queued' => 500, 'nextFrom' => null]),
        ]);
        $webhooks = self::client($server)->webhooks;
        $to = new \DateTimeImmutable('2026-12-21T01:00:00+01:00');
        $from = new \DateTime('2026-12-20T00:00:00Z');
        while ($from !== null) {
            $from = $webhooks->replay(self::ID, ['from' => $from, 'to' => $to, 'types' => ['order.created'], 'scope' => 'undelivered'])['nextFrom'];
        }

        $rest = ['to' => '2026-12-21T00:00:00.000Z', 'types' => ['order.created'], 'scope' => 'undelivered'];
        $this->assertSame(
            [['from' => '2026-12-20T00:00:00.000Z'] + $rest, ['from' => $nextFrom] + $rest],
            array_map(static fn (array $r): mixed => json_decode($r['body'], true), $server->requests()),
        );
    }

    public function testEveryDocumentedCodeComesThroughWithItsStatus(): void
    {
        $this->assertSame([
            'BAD_REQUEST' => 400, 'INVALID_CURSOR' => 400, 'VALIDATION_FAILED' => 400, 'UNAUTHENTICATED' => 401,
            'HTTP_402' => 402, 'FORBIDDEN' => 403, 'RATE_LIMITED' => 429, 'INTERNAL_ERROR' => 500,
            'SERVICE_UNAVAILABLE' => 503, 'WEBHOOK_DELIVERY_NOT_FOUND' => 404, 'WEBHOOK_ENDPOINT_NOT_FOUND' => 404,
            'WEBHOOK_DELIVERY_IN_FLIGHT' => 409, 'WEBHOOK_ENDPOINT_DISABLED' => 409, 'WEBHOOK_ENDPOINT_LIMIT' => 409,
            'WEBHOOK_FORMAT_LEGACY_ONLY' => 409, 'WEBHOOK_LEGACY_EVENTS_FIXED' => 409, 'WEBHOOK_EVENT_TYPE_UNKNOWN' => 422,
            'WEBHOOK_REPLAY_RANGE_INVALID' => 422, 'WEBHOOK_URL_INVALID' => 422, 'WEBHOOK_PING_RATE_LIMITED' => 429,
        ], ErrorCodes::WEBHOOK);
        $replies = [];
        foreach (ErrorCodes::WEBHOOK as $code => $status) {
            $replies[] = self::problem($status, $code);
        }
        $server = StubServer::replies($replies);
        $webhooks = self::client($server)->webhooks;
        foreach (ErrorCodes::WEBHOOK as $code => $status) {
            $e = self::failure(static fn () => $webhooks->getEndpoint(self::ID));
            $this->assertSame([$status, $code, "Words about {$code}.", 'call-1'], [$e->statusCode, $e->apiCode(), $e->getMessage(), $e->correlationId]);
        }
    }

    public function testAWrongFieldARefusedKeyAndAUsedUpQuotaAreAllReadable(): void
    {
        $errors = [['field' => 'url', 'message' => 'url should not be empty']];
        $quota = ['limit' => 100, 'remaining' => 0, 'resetAt' => '2026-12-30T00:00:00.000Z', 'resetIn' => 60];
        $server = StubServer::replies([
            self::problem(400, 'VALIDATION_FAILED', extra: ['errors' => $errors]),
            self::problem(403, 'FORBIDDEN', ['reason' => 'API_KEY_STORE_SUSPENDED', 'nextStep' => 'Contact support.']),
            self::problem(429, 'RATE_LIMITED', ['reason' => 'QUOTA_EXCEEDED', 'quota' => $quota]),
        ]);
        $webhooks = self::client($server)->webhooks;
        $create = static fn () => $webhooks->createEndpoint(self::BODY);

        $invalid = self::failure($create);
        $this->assertSame($errors, $invalid->errors);
        $this->assertSame(['code' => 'VALIDATION_FAILED', 'errors' => $errors], $invalid->details);
        $refused = self::failure($create);
        $this->assertSame(['API_KEY_STORE_SUSPENDED', 'Contact support.', []], [$refused->reason(), $refused->nextStep, $refused->errors]);
        $this->assertSame($quota, self::failure($create)->quota);
    }

    public function testTheErrorsAndQuotaOfTheirUsualPlacesWin(): void
    {
        $inDetails = [['field' => 'a', 'message' => 'in details']];
        $server = StubServer::replies([['status' => 400, 'body' => [
            'message' => 'x',
            'errors' => [['field' => 'b', 'message' => 'on top']],
            'quota' => ['limit' => 1],
            'details' => ['errors' => $inDetails, 'quota' => ['limit' => 2]],
        ]]]);
        $e = self::failure(static fn () => self::client($server)->webhooks->listEndpoints());

        $this->assertSame([$inDetails, ['limit' => 1]], [$e->errors, $e->quota]);
    }

    public function testUnknownValuesInAnAnswerDoNotFail(): void
    {
        $endpoint = ['format' => 'v9', 'status' => 'paused'];
        $delivery = ['status' => 'teleported', 'errorCode' => 'SOMETHING_NEW'];
        $server = StubServer::replies([StubServer::ok($endpoint), StubServer::ok($delivery)]);
        $webhooks = self::client($server)->webhooks;

        $this->assertSame($endpoint, $webhooks->getEndpoint(self::ID));
        $this->assertSame($delivery, $webhooks->getDelivery(self::ID));
    }

    public function testAnEmptyOrClimbingIdSendsNothing(): void
    {
        $server = StubServer::replies([StubServer::ok([])]);
        $webhooks = self::client($server)->webhooks;
        $calls = [
            'getEndpoint' => [], 'updateEndpoint' => [[]], 'deleteEndpoint' => [], 'rotateSecret' => [], 'ping' => [],
            'listDeliveries' => [], 'replay' => [['from' => 'a', 'to' => 'b']], 'getDelivery' => [], 'resendDelivery' => [],
        ];
        foreach ($calls as $name => $rest) {
            foreach (['', '.', '..'] as $bad) {
                try {
                    $webhooks->{$name}($bad, ...$rest);
                    $this->fail("{$name} took '{$bad}'");
                } catch (\InvalidArgumentException) {
                }
            }
        }
        $this->assertSame([], $server->requests());
    }
}
