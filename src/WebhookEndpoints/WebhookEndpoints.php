<?php

declare(strict_types=1);

namespace Waysdrop\WebhookEndpoints;

use Closure;
use Waysdrop\Storefront\Request;

/**
 * Webhook setup (`$client->webhooks`, `/v2/webhooks`): tell Waysdrop which address of yours to
 * call when something happens, see what was sent, and send it again. Secret key only, from your
 * server; none of it is billed. To check a webhook you receive, use `Waysdrop\Webhooks`.
 *
 * No call takes the display currency or an idempotency key, and nothing is retried for you.
 * Errors are `WaysdropException` with the code in `apiCode()` (see `ErrorCodes::WEBHOOK`); for a
 * refused key or a limit, `reason()` says exactly what is wrong. The answers with a `secret` are
 * plain arrays: don't log them.
 *
 * @phpstan-import-type WebhookEventCatalogue from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type CreateWebhookEndpoint from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type UpdateWebhookEndpoint from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookEndpoint from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookEndpointCreated from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookEndpointUpdated from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookEndpointList from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookEndpointDeleted from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookSecretRotated from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookPingSent from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type ListWebhookDeliveriesParams from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookDelivery from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookDeliveryDetail from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookDeliveryPage from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type ReplayWebhooks from \Waysdrop\Types\WebhookEndpointTypes
 * @phpstan-import-type WebhookReplayQueued from \Waysdrop\Types\WebhookEndpointTypes
 */
final class WebhookEndpoints
{
    private const ENDPOINTS = 'v2/webhooks/endpoints';

    /** @param Closure(string, string, string, array<string, mixed>|\stdClass, array<string, string>): mixed $send */
    public function __construct(private readonly Closure $send)
    {
    }

    /**
     * Every event type an endpoint can be sent, with what it means.
     *
     * @return WebhookEventCatalogue
     */
    public function listEventTypes(): array
    {
        /** @var WebhookEventCatalogue */
        return ($this->send)('GET', 'v2/webhooks/event-types', '', [], []);
    }

    /**
     * Adds an address. Save `secret` at once: it is shown only here. Not safe to repeat: a second
     * call makes a second endpoint, so after a lost answer look in `listEndpoints()` first. At
     * most 16 per account.
     *
     * @param CreateWebhookEndpoint $body
     * @return WebhookEndpointCreated
     */
    public function createEndpoint(array $body): array
    {
        /** @var WebhookEndpointCreated */
        return ($this->send)('POST', self::ENDPOINTS, '', $body, []);
    }

    /**
     * All your endpoints, newest first. There are no pages.
     *
     * @return WebhookEndpointList
     */
    public function listEndpoints(): array
    {
        /** @var WebhookEndpointList */
        return ($this->send)('GET', self::ENDPOINTS, '', [], []);
    }

    /** @return WebhookEndpoint */
    public function getEndpoint(string $endpointId): array
    {
        /** @var WebhookEndpoint */
        return ($this->send)('GET', self::endpointPath($endpointId), '', [], []);
    }

    /**
     * Changes the fields you send. `'description' => null` removes the note.
     *
     * @param UpdateWebhookEndpoint $body
     * @return WebhookEndpointUpdated
     */
    public function updateEndpoint(string $endpointId, array $body): array
    {
        /** @var WebhookEndpointUpdated */
        return ($this->send)('PATCH', self::endpointPath($endpointId), '', $body === [] ? new \stdClass() : $body, []);
    }

    /**
     * Deletes it for good. A second time is a 404 `WEBHOOK_ENDPOINT_NOT_FOUND`.
     *
     * @return WebhookEndpointDeleted
     */
    public function deleteEndpoint(string $endpointId): array
    {
        /** @var WebhookEndpointDeleted */
        return ($this->send)('DELETE', self::endpointPath($endpointId), '', [], []);
    }

    /**
     * Makes a new signing secret, shown only here. The old one goes on signing for a day, or
     * `$expiresInSeconds` (0 to 604800; 0 stops it at once): check with both until then.
     *
     * @return WebhookSecretRotated
     */
    public function rotateSecret(string $endpointId, ?int $expiresInSeconds = null): array
    {
        // Always an object: an empty PHP array would send no body.
        $body = $expiresInSeconds === null ? new \stdClass() : ['expiresInSeconds' => $expiresInSeconds];
        /** @var WebhookSecretRotated */
        return ($this->send)('POST', self::endpointPath($endpointId, '/secret/rotate'), '', $body, []);
    }

    /**
     * Sends a test event of type `ping`. At most 5 a minute per endpoint.
     *
     * @return WebhookPingSent
     */
    public function ping(string $endpointId): array
    {
        /** @var WebhookPingSent */
        return ($this->send)('POST', self::endpointPath($endpointId, '/ping'), '', [], []);
    }

    /**
     * What was sent to an endpoint, or is waiting.
     *
     * @param ListWebhookDeliveriesParams $params
     * @return WebhookDeliveryPage
     * @throws \InvalidArgumentException for a key that is not in `$params`
     */
    public function listDeliveries(string $endpointId, array $params = []): array
    {
        $params = Request::only($params, ['limit', 'cursor', 'status', 'eventType']);
        $query = Request::query([
            ['limit', Request::intOrNull($params['limit'] ?? null)],
            ['cursor', Request::stringOrNull($params['cursor'] ?? null)],
            ['status', Request::stringOrNull($params['status'] ?? null)],
            ['eventType', Request::stringOrNull($params['eventType'] ?? null)],
        ]);
        /** @var WebhookDeliveryPage */
        return ($this->send)('GET', self::endpointPath($endpointId, '/deliveries'), $query, [], []);
    }

    /**
     * Sends past events again, for example after your server was down. At most 500 a call: while
     * `nextFrom` is not null, call again with it as `from`. Your address can get an event it
     * already has: skip those by `event.id`.
     *
     * @param ReplayWebhooks $body
     * @return WebhookReplayQueued
     */
    public function replay(string $endpointId, array $body): array
    {
        foreach (['from', 'to'] as $key) {
            if (isset($body[$key])) {
                $body[$key] = Request::isoUtc($body[$key]);
            }
        }
        /** @var WebhookReplayQueued */
        return ($this->send)('POST', self::endpointPath($endpointId, '/replay'), '', $body, []);
    }

    /**
     * One delivery, with the exact body we sent. Accepted ones are kept 28 days.
     *
     * @return WebhookDeliveryDetail
     */
    public function getDelivery(string $deliveryId): array
    {
        /** @var WebhookDeliveryDetail */
        return ($this->send)('GET', self::deliveryPath($deliveryId), '', [], []);
    }

    /**
     * Sends one delivery again now, whatever became of it before.
     *
     * @return WebhookDelivery
     */
    public function resendDelivery(string $deliveryId): array
    {
        /** @var WebhookDelivery */
        return ($this->send)('POST', self::deliveryPath($deliveryId, '/resend'), '', [], []);
    }

    private static function endpointPath(string $endpointId, string $rest = ''): string
    {
        return self::ENDPOINTS . '/' . Request::seg($endpointId) . $rest;
    }

    private static function deliveryPath(string $deliveryId, string $rest = ''): string
    {
        return 'v2/webhooks/deliveries/' . Request::seg($deliveryId) . $rest;
    }
}
