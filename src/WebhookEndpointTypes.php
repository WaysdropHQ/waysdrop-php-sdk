<?php

declare(strict_types=1);

namespace Waysdrop\Types;

/**
 * Shapes of webhook setup (`$client->webhooks`, `/v2/webhooks`) for static analysis and IDE
 * autocomplete. Field for field the same as the Node SDK's `src/webhook-endpoints.ts`.
 *
 * - A field the API sends as `null` is `T|null` (the key is always there). `key?:` can be left
 *   out of the JSON.
 * - What comes back from the server is open (`'A'|'B'|string`): an unknown value is still a
 *   valid response. What you send is closed.
 *
 * `v2`: signed with the endpoint's own secret. `legacy`: the old `{event, data}` format, only on
 * endpoints made from an API key's old webhook address. New endpoints are always `v2`.
 * @phpstan-type WebhookEndpointFormat 'v2'|'legacy'
 * @phpstan-type WebhookEndpointStatus 'enabled'|'disabled'
 * Who switched it off. `manual`: you did. `gone`: your address answered 410. `failing`: your
 * address accepted nothing for 3 days.
 * @phpstan-type WebhookEndpointDisabledReason 'manual'|'gone'|'failing'|string
 * `failed`: we stopped trying. `cancelled`: the endpoint was switched off or deleted before it
 * could be sent.
 * @phpstan-type WebhookDeliveryStatus 'pending'|'sending'|'succeeded'|'failed'|'cancelled'
 * Why the last attempt failed. `HTTP_STATUS`: your address answered with an error, see
 * `responseStatus`. New codes can be added.
 * @phpstan-type WebhookDeliveryErrorCode 'TIMEOUT'|'CONNECTION_FAILED'|'DNS_FAILED'|'TLS_FAILED'|'URL_REFUSED'|'HTTP_STATUS'|'REDIRECT_NOT_FOLLOWED'|'API_KEY_INACTIVE'|'NOT_A_LEGACY_EVENT'|'NOT_A_V2_EVENT'|'INTERNAL_ERROR'|'ENDPOINT_DISABLED'|'MAX_ATTEMPTS'|'DEADLINE_EXCEEDED'|string
 *
 * About the signing secret, never the secret itself: `prefix` is its first 10 characters,
 * `previousExpiresAt` until when the secret before it still signs.
 * @phpstan-type WebhookSecretInfo array{prefix: string, createdAt: string, previousExpiresAt: string|null}
 *
 * An address of yours that Waysdrop sends events to. `enabledEvents` are event types, or `*` for
 * every event, also the ones added later. `apiKeyId` is the key a `legacy` endpoint belongs to;
 * `failingSince` is since when every attempt failed.
 * @phpstan-type WebhookEndpoint array{
 *   id: string,
 *   url: string,
 *   description: string|null,
 *   enabledEvents: list<string>,
 *   apiVersion: string,
 *   format: WebhookEndpointFormat|string,
 *   status: WebhookEndpointStatus|string,
 *   disabledReason: WebhookEndpointDisabledReason|null,
 *   disabledAt: string|null,
 *   livemode: bool,
 *   apiKeyId: string|null,
 *   secret: WebhookSecretInfo|null,
 *   failingSince: string|null,
 *   lastSuccessAt: string|null,
 *   createdAt: string,
 *   updatedAt: string
 * }
 *
 * `url` is `https`, reachable from the internet, on port 443 or 1024 to 65535, without a user
 * name or password, at most 2048 characters. `enabledEvents` takes 1 to 40; `ping` can't be
 * chosen. `description` is a note for your team, at most 280 characters. Without `apiVersion`,
 * the newest one.
 * @phpstan-type CreateWebhookEndpoint array{url: string, enabledEvents: list<string>, description?: string, apiVersion?: string}
 * A field left out stays as it is. `description => null` removes the note (an empty text changes
 * nothing). `enabledEvents` replaces the whole list. `format => 'v2'` moves a `legacy` endpoint
 * to the new format, with no way back. `status => 'disabled'` also cancels what was waiting.
 * @phpstan-type UpdateWebhookEndpoint array{url?: string, description?: string|null, enabledEvents?: list<string>, apiVersion?: string, format?: WebhookEndpointFormat, status?: WebhookEndpointStatus}
 *
 * `secret` (`whsec_...`) checks the signature. Save it now: it is never shown again. Don't log it.
 * @phpstan-type WebhookEndpointCreated array{endpoint: WebhookEndpoint, secret: string}
 * `secret` is there only when a `legacy` endpoint without one moved to `v2`.
 * @phpstan-type WebhookEndpointUpdated array{endpoint: WebhookEndpoint, secret?: string}
 * @phpstan-type WebhookEndpointList array{items: list<WebhookEndpoint>}
 * @phpstan-type WebhookEndpointDeleted array{id: string, deleted: bool}
 * The new secret, and when the old one stops signing (null when it already has).
 * @phpstan-type WebhookSecretRotated array{secret: string, previousExpiresAt: string|null}
 * @phpstan-type WebhookPingSent array{eventId: string, deliveryId: string}
 *
 * `object` is what `data.object` is in this event.
 * @phpstan-type WebhookEventTypeInfo array{type: string, object: string, description: string}
 * @phpstan-type WebhookEventCatalogue array{apiVersions: list<string>, types: list<WebhookEventTypeInfo>}
 *
 * One event on its way to one endpoint, with all its attempts. `id` is the same as the
 * `Waysdrop-Delivery-Id` header, `eventId` as `event.id` in what you receive. `eventType` is the
 * old name on a `legacy` endpoint. `deadlineAt` is when we stop trying; `responseBody` the first
 * 1024 characters of what your address answered.
 * @phpstan-type WebhookDelivery array{
 *   id: string,
 *   endpointId: string,
 *   eventId: string,
 *   eventType: string,
 *   status: WebhookDeliveryStatus|string,
 *   attempts: int,
 *   nextAttemptAt: string|null,
 *   lastAttemptAt: string|null,
 *   deadlineAt: string,
 *   responseStatus: int|null,
 *   latencyMs: int|null,
 *   errorCode: WebhookDeliveryErrorCode|null,
 *   responseBody: string|null,
 *   createdAt: string,
 *   updatedAt: string
 * }
 * `request.body` is the exact text we sent; null before the first attempt.
 * @phpstan-type WebhookDeliveryDetail WebhookDelivery&array{request: array{body: string|null}}
 * `limit` is 1 to 50 (default 20), `cursor` the `page.nextCursor` of the page before.
 * @phpstan-type ListWebhookDeliveriesParams array{limit?: int, cursor?: string, status?: WebhookDeliveryStatus, eventType?: string}
 * Newest first. `nextCursor` is null on the last page.
 * @phpstan-type WebhookDeliveryPage array{items: list<WebhookDelivery>, page: array{limit: int, nextCursor: string|null}}
 *
 * From `from` (at most 28 days ago) up to, not including, `to` (at most 7 days later). `types`:
 * at most 40, left out means everything the endpoint is sent. `scope`: `all` (default) also what
 * your address accepted, `undelivered` what it never accepted or was never sent, `failed` only
 * what was tried and could not be sent.
 * @phpstan-type ReplayWebhooks array{from: \DateTimeInterface|string, to: \DateTimeInterface|string, types?: list<string>, scope?: 'all'|'undelivered'|'failed'}
 * `nextFrom` is not null when there is more: call again with it as `from`.
 * @phpstan-type WebhookReplayQueued array{queued: int, nextFrom: string|null}
 */
final class WebhookEndpointTypes
{
}
