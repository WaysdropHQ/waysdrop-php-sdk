<?php

declare(strict_types=1);

namespace Waysdrop;

/**
 * A v2 webhook was refused. Answer the request with 400 (or 401) and do not act on it.
 * The message never contains the body, the header, a signature or a secret.
 *
 * `$reason` is one of `REASONS`, in the order the checks run (the same six codes in every
 * Waysdrop SDK, `fixtures/webhooks/v2/signature.json`).
 */
final class WebhookSignatureException extends \RuntimeException
{
    public const MISSING_HEADER = 'MISSING_HEADER';
    public const NO_SECRETS = 'NO_SECRETS';
    public const MALFORMED_HEADER = 'MALFORMED_HEADER';
    public const TIMESTAMP_OUT_OF_TOLERANCE = 'TIMESTAMP_OUT_OF_TOLERANCE';
    public const SIGNATURE_MISMATCH = 'SIGNATURE_MISMATCH';
    public const INVALID_JSON = 'INVALID_JSON';

    public const REASONS = [
        self::MISSING_HEADER,
        self::NO_SECRETS,
        self::MALFORMED_HEADER,
        self::TIMESTAMP_OUT_OF_TOLERANCE,
        self::SIGNATURE_MISMATCH,
        self::INVALID_JSON,
    ];

    private const MESSAGES = [
        self::MISSING_HEADER => 'The Waysdrop-Signature header is missing or empty',
        self::NO_SECRETS => 'No webhook signing secret is configured',
        self::MALFORMED_HEADER => 'The Waysdrop-Signature header is malformed',
        self::TIMESTAMP_OUT_OF_TOLERANCE => 'The webhook timestamp is outside the allowed tolerance',
        self::SIGNATURE_MISMATCH => 'No signature in the header matches the body for any configured secret',
        self::INVALID_JSON => 'The signed webhook body is not valid JSON',
    ];

    /** @param 'MISSING_HEADER'|'NO_SECRETS'|'MALFORMED_HEADER'|'TIMESTAMP_OUT_OF_TOLERANCE'|'SIGNATURE_MISMATCH'|'INVALID_JSON' $reason */
    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::MESSAGES[$reason]);
    }

    /** True when `$err` is a `WebhookSignatureException`, optionally with this `$reason`. */
    public static function is(mixed $err, ?string $reason = null): bool
    {
        return $err instanceof self && ($reason === null || $err->reason === $reason);
    }
}
