<?php

declare(strict_types=1);

namespace Waysdrop\Courier;

/**
 * A call to the Courier API that did not work. Switch on `$errorCode`, never on the message;
 * for a code you don't know, go by `$statusCode`.
 *
 * PHP's own exceptions already have a `code`, so the API's `code` is `$errorCode` here.
 * `getCode()` is the HTTP status, 0 when there was no answer.
 *
 * It never contains your API key. A mistake in the call itself, such as an empty id, is an
 * `\InvalidArgumentException` instead, before anything is sent.
 */
final class CourierError extends \RuntimeException
{
    /** The network failed: no connection, or it was cut off. Made by the SDK. */
    public const CONNECTION_FAILED = 'CONNECTION_FAILED';

    /** No answer in time. Made by the SDK. */
    public const REQUEST_TIMED_OUT = 'REQUEST_TIMED_OUT';

    /** Something else answered, such as a proxy: not the courier API's JSON. Made by the SDK. */
    public const UNEXPECTED_RESPONSE = 'UNEXPECTED_RESPONSE';

    /**
     * Every error code of the API: its HTTP status, what it means and what to do. The three
     * codes above come from the SDK and are not in this list. New codes can appear.
     */
    public const CODES = CourierContract::ERROR_CODES;

    /**
     * @param string $errorCode The stable name of the problem, such as `CODE_INVALID`.
     * @param string $message What went wrong, for people.
     * @param string $nextStep What to do now, in a sentence for you and your team.
     * @param string $operation The method you called, such as `acceptJob`.
     * @param int|null $statusCode The HTTP status. Null when there was no answer.
     * @param array<string, mixed> $details More for your code, such as `errors` (each wrong field),
     *   `attemptsLeft`, `reason`, `refusal`, `canFailAt`, `distanceM`, `scope` or `limit`. Which
     *   ones there are depends on the code.
     * @param string|null $correlationId The id of this call. Log it, and send it to Waysdrop support.
     *   Null when there was no answer.
     * @param int|null $retryAfterSeconds Wait this long before you try again. Null when Waysdrop didn't say.
     * @param string|null $idempotencyKey The key this write was sent with, also when the client made
     *   it. Send it again to repeat the same action safely. Null for a call that has none.
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly string $nextStep,
        public readonly string $operation,
        public readonly ?int $statusCode = null,
        public readonly array $details = [],
        public readonly ?string $correlationId = null,
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?string $idempotencyKey = null,
    ) {
        parent::__construct($message, $statusCode ?? 0);
    }

    /** True when `$e` is a `CourierError` with this `$errorCode`. */
    public static function isCode(\Throwable $e, string $errorCode): bool
    {
        return $e instanceof self && $e->errorCode === $errorCode;
    }
}
