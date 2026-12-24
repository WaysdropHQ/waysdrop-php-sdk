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
        'price_offer.updated',
    ];

    /**
     * True when `$event` (a decoded v2 event) is an array whose `type` is a Storefront event
     * type, and is `$type` when given. A type check only (O(1)): it never looks at `data`.
     * It does not verify the signature: check it on the raw body first (`verifySignature`),
     * then `json_decode`. An `inventory.updated` object id is `<branchId>:<item id>`, not a UUID.
     *
     * @phpstan-assert-if-true array{type: string} $event
     * @param 'product.updated'|'product.deleted'|'inventory.updated'|'offer.updated'|'store.updated'|'price_offer.updated'|null $type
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

    public static function verifySignature(string $rawBody, ?string $signatureHeader, #[\SensitiveParameter] string $apiKey): bool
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

    // ------------------------------------------------------------ signature (v2)

    /** The request header that carries the v2 signature. */
    public const V2_SIGNATURE_HEADER = 'Waysdrop-Signature';

    /** Default allowed clock difference between Waysdrop and you, in seconds. */
    public const V2_DEFAULT_TOLERANCE_SECONDS = 300;

    private const V2_MAX_HEADER_BYTES = 1024;
    private const V2_MAX_SIGNATURES = 8;

    /**
     * Verifies the `Waysdrop-Signature` header of a v2 webhook against the RAW request body
     * (the exact bytes received, never a re-serialised object). Throws
     * `WebhookSignatureException` on any failure; returns normally only when a v1 signature
     * matches one of your secrets and the timestamp is within tolerance. Pass every live
     * secret during a rotation (current and previous).
     *
     * `$secrets` is one secret or a list; empty and unset entries are skipped, so an unset
     * env var is NO_SECRETS, not a crash. `$now` returns unix SECONDS (not milliseconds),
     * for tests. Bad options throw `\InvalidArgumentException`, never a pass.
     *
     * Every secret is compared with every v1 signature in constant time, with no early exit.
     * O(S * V + S * body length) for S secrets and V <= 8 signatures.
     *
     * @param string|array<array-key, string|null>|null $secrets
     * @param (callable(): (int|float))|null $now
     * @throws WebhookSignatureException
     * @throws \InvalidArgumentException
     */
    public static function verifyWebhookV2(
        string $rawBody,
        ?string $header,
        #[\SensitiveParameter] string|array|null $secrets,
        int $toleranceSeconds = self::V2_DEFAULT_TOLERANCE_SECONDS,
        ?callable $now = null,
    ): void {
        if ($header === null || $header === '') {
            throw new WebhookSignatureException(WebhookSignatureException::MISSING_HEADER);
        }
        $usable = self::usableSecrets($secrets);
        if ($usable === []) {
            throw new WebhookSignatureException(WebhookSignatureException::NO_SECRETS);
        }
        [$timestamp, $timestampText, $signatures] = self::parseSignatureHeader($header);
        [$tolerance, $nowSec] = self::resolveOptions($toleranceSeconds, $now);
        if (abs($nowSec - $timestamp) > $tolerance) {
            throw new WebhookSignatureException(WebhookSignatureException::TIMESTAMP_OUT_OF_TOLERANCE);
        }

        // The MAC covers `t` as sent, not a re-formatted integer.
        $message = $timestampText . '.' . $rawBody;
        $matched = false;
        foreach ($usable as $secret) {
            $expected = hash_hmac('sha256', $message, $secret, true);
            foreach ($signatures as $signature) {
                // Both are 32 bytes: the parser only keeps 64-hex values.
                $matched = hash_equals($expected, $signature) || $matched;
            }
        }
        if (!$matched) {
            throw new WebhookSignatureException(WebhookSignatureException::SIGNATURE_MISMATCH);
        }
    }

    /**
     * Verifies the signature (as `verifyWebhookV2`), then parses the body as a v2 event. A
     * signed body that is not UTF-8 JSON (a BOM, NaN, invalid UTF-8 and trailing text
     * included) throws `INVALID_JSON`, and so does a JSON value that is not an object or
     * list. The shape is not checked further: the body is signed by Waysdrop.
     *
     * The event's `type` is not checked against a list: Waysdrop adds types over time, so
     * keep a default branch when you switch on it.
     *
     * On `order.*` and `payment.*` events, `total` and the other amounts are in US dollars; what the
     * shopper pays is in `charge`, in their currency (null on an old order).
     *
     * @param string|array<array-key, string|null>|null $secrets
     * @param (callable(): (int|float))|null $now
     * @return array<string, mixed>
     * @throws WebhookSignatureException
     * @throws \InvalidArgumentException
     */
    public static function constructWebhookEventV2(
        string $rawBody,
        ?string $header,
        #[\SensitiveParameter] string|array|null $secrets,
        int $toleranceSeconds = self::V2_DEFAULT_TOLERANCE_SECONDS,
        ?callable $now = null,
    ): array {
        self::verifyWebhookV2($rawBody, $header, $secrets, $toleranceSeconds, $now);
        try {
            $event = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new WebhookSignatureException(WebhookSignatureException::INVALID_JSON);
        }
        if (!is_array($event)) {
            throw new WebhookSignatureException(WebhookSignatureException::INVALID_JSON);
        }
        return $event;
    }

    /**
     * `t=<1-12 digits>,v1=<64 lowercase hex>[,v1=...]`. Unknown keys (a future `v2=`) and v1
     * values that are not 64 lowercase hex are ignored; at most the first 8 usable v1 values
     * are kept. No whitespace is trimmed. A header over 1024 bytes or with any non-ASCII
     * byte, a part without a key (`=` missing or first), a repeated or bad `t`, no `t`, or
     * no usable v1 is malformed. O(header length), bounded by 1024.
     *
     * @return array{0: int, 1: string, 2: list<string>} the timestamp, the `t` digits as sent, the signatures as 32 raw bytes
     */
    private static function parseSignatureHeader(string $header): array
    {
        // `\A..\z` (not `^..$`, where `$` allows a trailing newline); no /u, so bytes.
        if (strlen($header) > self::V2_MAX_HEADER_BYTES || preg_match('/[\x80-\xFF]/', $header) === 1) {
            throw new WebhookSignatureException(WebhookSignatureException::MALFORMED_HEADER);
        }
        $timestampText = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $eq = strpos($part, '=');
            if ($eq === false || $eq === 0) {
                throw new WebhookSignatureException(WebhookSignatureException::MALFORMED_HEADER);
            }
            $key = substr($part, 0, $eq);
            $value = substr($part, $eq + 1);
            if ($key === 't') {
                if ($timestampText !== null || preg_match('/\A[0-9]{1,12}\z/', $value) !== 1) {
                    throw new WebhookSignatureException(WebhookSignatureException::MALFORMED_HEADER);
                }
                $timestampText = $value;
            } elseif (
                $key === 'v1'
                && count($signatures) < self::V2_MAX_SIGNATURES
                && preg_match('/\A[0-9a-f]{64}\z/', $value) === 1
            ) {
                $signatures[] = (string) hex2bin($value);
            }
        }
        if ($timestampText === null || $signatures === []) {
            throw new WebhookSignatureException(WebhookSignatureException::MALFORMED_HEADER);
        }
        return [(int) $timestampText, $timestampText, $signatures];
    }

    /**
     * @param string|array<array-key, mixed>|null $secrets
     * @return list<string>
     */
    private static function usableSecrets(#[\SensitiveParameter] string|array|null $secrets): array
    {
        $list = is_string($secrets) ? [$secrets] : ($secrets ?? []);
        $usable = [];
        foreach ($list as $secret) {
            if (is_string($secret) && $secret !== '') {
                $usable[] = $secret;
            }
        }
        return $usable;
    }

    /**
     * @param (callable(): (int|float))|null $now
     * @return array{0: int, 1: int|float}
     */
    private static function resolveOptions(int $toleranceSeconds, ?callable $now): array
    {
        if ($toleranceSeconds < 0) {
            throw new \InvalidArgumentException('toleranceSeconds must be >= 0');
        }
        $nowSec = $now !== null ? $now() : time();
        if (!is_int($nowSec) && !(is_float($nowSec) && is_finite($nowSec))) {
            throw new \InvalidArgumentException('now() must return unix seconds');
        }
        return [$toleranceSeconds, $nowSec];
    }
}
