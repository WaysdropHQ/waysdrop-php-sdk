<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

/**
 * What the Storefront groups share: path segments, the query string, and the per-call headers.
 * Every method either returns a value or throws `\InvalidArgumentException` before any request.
 *
 * @internal
 */
final class Request
{
    public const SHOPPER_TOKEN_HEADER = 'X-Shopper-Token';
    public const IDEMPOTENCY_KEY_HEADER = 'Idempotency-Key';

    /** The `Idempotency-Key` rule of the server. */
    private const IDEMPOTENCY_KEY = '/^[A-Za-z0-9_.:-]{1,255}$/D';

    private function __construct()
    {
    }

    /**
     * A path segment, escaped. An empty one would reach another route (`.../deliveries/` is
     * the list), and `.` and `..` are resolved away from the address, so all three are refused.
     */
    public static function seg(string $value): string
    {
        if ($value === '' || $value === '.' || $value === '..') {
            throw new \InvalidArgumentException('An id or reference for the address is empty, "." or "..": it would reach another route, so nothing was sent.');
        }
        return rawurlencode($value);
    }

    /** `api/stores/{storeId}` plus `$rest`. */
    public static function storePath(string $storeId, string $rest = ''): string
    {
        return 'api/stores/' . self::seg($storeId) . $rest;
    }

    /**
     * A query string from name/value pairs (a repeated name repeats in order), RFC 3986 encoded.
     * Pairs whose value is null are left out; no `?` and no string at all when nothing is set.
     *
     * @param list<array{0: string, 1: string|int|null}> $pairs
     */
    public static function query(array $pairs): string
    {
        $parts = [];
        foreach ($pairs as [$name, $value]) {
            if ($value !== null) {
                $parts[] = rawurlencode($name) . '=' . rawurlencode((string) $value);
            }
        }
        return implode('&', $parts);
    }

    /**
     * The `limit` and `cursor` pairs of a page, plus any `$extra` names allowed for this call.
     * An unknown key is refused: these routes reject unknown query fields with 400, and a typo
     * (or the client's display currency) must not be dropped silently.
     *
     * @param array<string, mixed> $params
     * @param list<string> $allowed
     * @return array<string, mixed>
     */
    public static function only(array $params, array $allowed): array
    {
        $unknown = array_diff(array_keys($params), $allowed);
        if ($unknown !== []) {
            throw new \InvalidArgumentException('unknown query field: ' . implode(', ', array_map('strval', $unknown)));
        }
        return $params;
    }

    /**
     * @param array<string, mixed> $page
     * @return list<array{0: string, 1: string|int|null}>
     */
    public static function pagePairs(array $page): array
    {
        $page = self::only($page, ['limit', 'cursor']);
        return [['limit', self::intOrNull($page['limit'] ?? null)], ['cursor', self::stringOrNull($page['cursor'] ?? null)]];
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value !== null && !is_string($value)) {
            throw new \InvalidArgumentException('a query field must be a string');
        }
        return $value;
    }

    public static function intOrNull(mixed $value): ?int
    {
        if ($value !== null && !is_int($value)) {
            throw new \InvalidArgumentException('limit must be an int');
        }
        return $value;
    }

    /** An ISO 8601 UTC string with milliseconds and a `Z`; a string is sent as given. */
    public static function isoUtc(\DateTimeInterface|string $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        return \DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * @return array<string, string> `X-Shopper-Token`, or no header when optional and null
     * @throws \InvalidArgumentException when a required token is empty, or a token has a space or line break
     */
    public static function shopperHeaders(#[\SensitiveParameter] ?string $shopperToken, bool $required): array
    {
        if ($shopperToken === null && !$required) {
            return [];
        }
        if ($shopperToken === null || $shopperToken === '') {
            throw new \InvalidArgumentException('shopperToken is required: sign the shopper in first');
        }
        // Guzzle repeats a header it cannot send in its error, so check here and repeat nothing.
        if (preg_match('/\A[\x21-\x7E]+\z/', $shopperToken) !== 1) {
            throw new \InvalidArgumentException('shopperToken is empty, or has a space, line break or other character that can\'t be in it. Sign the shopper in again.');
        }
        return [self::SHOPPER_TOKEN_HEADER => $shopperToken];
    }

    /**
     * @return array<string, string>
     * @throws \InvalidArgumentException when the key is malformed
     */
    public static function keyHeaders(string $idempotencyKey): array
    {
        if (preg_match(self::IDEMPOTENCY_KEY, $idempotencyKey) !== 1) {
            throw new \InvalidArgumentException('idempotencyKey must match ^[A-Za-z0-9_.:-]{1,255}$');
        }
        return [self::IDEMPOTENCY_KEY_HEADER => $idempotencyKey];
    }
}
