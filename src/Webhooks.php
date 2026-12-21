<?php

declare(strict_types=1);

namespace Waysdrop;

/**
 * @phpstan-import-type WebhookEnvelope from Types\ResponseTypes
 */
final class Webhooks
{
    /** The Storefront webhook v2 event types (API 3.1.0), in this order. */
    public const STOREFRONT_EVENT_TYPES = [
        'product.updated',
        'product.deleted',
        'inventory.updated',
        'offer.updated',
        'store.updated',
    ];

    /**
     * True when `$event` (a decoded v2 event) is an array whose `type` is a Storefront event
     * type, and is `$type` when given. A type check only (O(1)): it never looks at `data`.
     * It does not verify the signature: check it on the raw body first (`verifySignature`),
     * then `json_decode`. An `inventory.updated` object id is `<branchId>:<item id>`, not a UUID.
     *
     * @phpstan-assert-if-true array{type: string} $event
     * @param 'product.updated'|'product.deleted'|'inventory.updated'|'offer.updated'|'store.updated'|null $type
     */
    public static function isStorefrontWebhookEvent(mixed $event, ?string $type = null): bool
    {
        if (!is_array($event)) {
            return false;
        }
        $kind = $event['type'] ?? null;
        return is_string($kind)
            && in_array($kind, self::STOREFRONT_EVENT_TYPES, true)
            && ($type === null || $kind === $type);
    }

    public static function verifySignature(string $rawBody, ?string $signatureHeader, string $apiKey): bool
    {
        if ($signatureHeader === null || $signatureHeader === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $apiKey);
        return hash_equals($expected, $signatureHeader);
    }

    /** @return WebhookEnvelope */
    public static function parseWebhook(string $rawBody): array
    {
        /** @var array{event?: string, data?: array<string, mixed>} $payload */
        $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        if (!isset($payload['event'], $payload['data'])) {
            throw new \InvalidArgumentException('Invalid webhook payload: expected { event, data }');
        }
        return ['event' => $payload['event'], 'data' => $payload['data']];
    }
}
