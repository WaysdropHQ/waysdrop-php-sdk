<?php

declare(strict_types=1);

namespace Waysdrop;

/**
 * @phpstan-import-type WebhookEnvelope from Types\ResponseTypes
 */
final class Webhooks
{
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
