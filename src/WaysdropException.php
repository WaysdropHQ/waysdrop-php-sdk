<?php

declare(strict_types=1);

namespace Waysdrop;

/**
 * Not final: `RecipientPhoneRequiredException` extends it.
 */
class WaysdropException extends \RuntimeException
{
    /**
     * `details.code` values the multi-stop routes return (API 3.0.0), with their HTTP
     * status. The API adds codes over time: match on these, and fall back on
     * `$statusCode` for any other.
     */
    public const MULTI_STOP_ERROR_STATUS = [
        'STOPS_INVALID_INPUT' => 400,
        'DELIVERY_PRICING_BLOCKED' => 400,
        'IDEMPOTENCY_KEY_REQUIRED' => 400,
        'IDEMPOTENCY_KEY_INVALID' => 400,
        'INSUFFICIENT_FUNDS' => 402,
        'API_KEY_SCOPE_REQUIRED' => 403,
        'QUOTE_NOT_FOUND' => 404,
        'QUOTE_CONSUMED' => 409,
        'QUOTE_STALE' => 409,
        'CHECKOUT_LINK_UNAVAILABLE' => 409,
        'IDEMPOTENCY_KEY_REUSED' => 409,
        'IDEMPOTENCY_REQUEST_IN_PROGRESS' => 409,
        'IDEMPOTENCY_RESPONSE_UNAVAILABLE' => 409,
        'QUOTE_EXPIRED' => 410,
        'TOO_MANY_STOPS' => 422,
        'PACKAGE_REFS_INVALID' => 422,
        'PACKAGE_NOT_FOUND' => 422,
        'ADDRESS_NOT_FOUND' => 422,
        'ADDRESS_OUT_OF_SERVICE_AREA' => 422,
        'ADDRESS_PIN_MISMATCH' => 422,
        'TIME_WINDOW_INFEASIBLE' => 422,
        'ROUTE_UNREACHABLE' => 422,
        'CAPACITY_EXCEEDED' => 422,
        'PRICING_UNAVAILABLE' => 422,
        'PACKAGE_TOO_HEAVY_FOR_TYPE' => 422,
        'PACKAGE_TYPE_VEHICLE_NOT_ALLOWED' => 422,
        'PACKAGE_TYPES_INCOMPATIBLE' => 422,
        'NO_EQUIPPED_COURIERS' => 422,
        'POD_UNAVAILABLE' => 422,
        'PAYMENT_METHOD_UNAVAILABLE' => 422,
        'RECIPIENT_PHONE_REQUIRED' => 422,
        'MAPS_UPSTREAM_UNAVAILABLE' => 503,
    ];

    /** `details.reason` of RECIPIENT_PHONE_REQUIRED. */
    public const DROP_CODE_UNREACHABLE = 'DROP_CODE_UNREACHABLE';

    /**
     * @param array<string, mixed>|null $details
     * @param array<string, mixed>|null $quota
     * @param int|null $retryAfterSeconds From the Retry-After header (429, 409 IDEMPOTENCY_REQUEST_IN_PROGRESS), when sent
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?array $details = null,
        public readonly ?array $quota = null,
        public readonly ?string $path = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    /** The API's machine-readable code from details.code (e.g. PACKAGE_SIZE_REMOVED), or null. */
    public function apiCode(): ?string
    {
        $code = $this->details['code'] ?? null;
        return is_string($code) ? $code : null;
    }

    /** details.field: the request field at fault (e.g. dropoffs[2].recipient.phone), or null. */
    public function field(): ?string
    {
        $field = $this->details['field'] ?? null;
        return is_string($field) ? $field : null;
    }

    /** details.reason: a finer machine reason (e.g. DROP_CODE_UNREACHABLE, COURIERS_DIFFER), or null. */
    public function reason(): ?string
    {
        $reason = $this->details['reason'] ?? null;
        return is_string($reason) ? $reason : null;
    }

    /** True when `$e` is a WaysdropException with this details.code. */
    public static function isCode(\Throwable $e, string $code): bool
    {
        return $e instanceof self && $e->apiCode() === $code;
    }
}
