<?php

declare(strict_types=1);

namespace Waysdrop;

/**
 * 422 RECIPIENT_PHONE_REQUIRED: a drop-off that is completed only with its delivery code
 * has no phone to send the code to. Add `recipient.phone` to that drop-off, or create with
 * `requireDeliveryProofCode: false` when no drop-off has `payOnDelivery`. Nothing was charged.
 */
final class RecipientPhoneRequiredException extends WaysdropException
{
    /** `dropoffs[i].recipient.phone`; `dropoffs.recipient.phone` when the API names none. */
    public readonly string $field;

    /** Index into your `dropoffs`, or null when the field names none. */
    public readonly ?int $dropoffIndex;

    /**
     * @param array<string, mixed>|null $details
     * @param array<string, mixed>|null $quota
     */
    public function __construct(
        string $message,
        int $statusCode,
        ?array $details = null,
        ?array $quota = null,
        ?string $path = null,
        ?int $retryAfterSeconds = null,
        ?string $correlationId = null,
    ) {
        parent::__construct($message, $statusCode, $details, $quota, $path, $retryAfterSeconds, $correlationId);
        $this->field = parent::field() ?? 'dropoffs.recipient.phone';
        $this->dropoffIndex = preg_match('/^dropoffs\[([0-9]+)\]/', $this->field, $m) === 1 ? (int) $m[1] : null;
    }

    public function field(): string
    {
        return $this->field;
    }
}
