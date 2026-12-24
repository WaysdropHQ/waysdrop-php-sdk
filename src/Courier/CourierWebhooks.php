<?php

declare(strict_types=1);

namespace Waysdrop\Courier;

use Waysdrop\WebhookSignatureException;
use Waysdrop\Webhooks;

/**
 * The webhooks Waysdrop sends your courier company. Needs no client and no API key.
 *
 * @phpstan-import-type CourierEvent from CourierTypes
 */
final class CourierWebhooks
{
    /** The ten event types, `ping` included: what the test button on the courier website sends. */
    public const EVENT_TYPES = CourierContract::EVENT_TYPES;

    /** The request header with the signature. In `$_SERVER` it is `HTTP_WAYSDROP_SIGNATURE`. */
    public const SIGNATURE_HEADER = Webhooks::V2_SIGNATURE_HEADER;

    private function __construct()
    {
    }

    /**
     * Checks that a webhook came from Waysdrop, and gives you the event.
     *
     * Then switch on `$event['type']`: `$event['data']['object']` has that event's fields. Keep a
     * `default` branch that does nothing, and answer 2xx there too: a type this version does not
     * know still comes through. The test button on the courier website sends `ping`, which is
     * not about a job. From a live address a `ping` has `livemode` true.
     *
     * @param mixed $rawBody A string: the bytes exactly as they arrived, not the parsed JSON, from
     *   `file_get_contents('php://input')`, `$request->getContent()` or `(string) $request->getBody()`.
     * @param string|list<string>|null $signatureHeader The `Waysdrop-Signature` header.
     * @param string|array<array-key, string|null>|null $secrets The secret of this webhook address
     *   (`whsec_...`). While you replace it, pass the new one and the old one; unset ones are skipped.
     * @param int $toleranceSeconds How old, or how far ahead, the message may be. Default 300.
     * @param (callable(): (int|float))|null $now Unix seconds, for tests.
     * @return CourierEvent
     * @throws WebhookSignatureException when it did not come from Waysdrop or is too old (`$reason`
     *   says which of six): answer with status 400 and do nothing with it
     * @throws \InvalidArgumentException when `$rawBody` is not the raw text
     */
    public static function constructCourierEvent(
        mixed $rawBody,
        string|array|null $signatureHeader,
        #[\SensitiveParameter] string|array|null $secrets,
        int $toleranceSeconds = Webhooks::V2_DEFAULT_TOLERANCE_SECONDS,
        ?callable $now = null,
    ): array {
        if (!is_string($rawBody)) {
            throw new \InvalidArgumentException("rawBody must be the raw bytes of the request, not parsed JSON. In plain PHP use file_get_contents('php://input'), in Laravel \$request->getContent().");
        }
        // Two headers are joined into one malformed one, which is refused.
        $header = is_array($signatureHeader) ? implode(',', $signatureHeader) : $signatureHeader;
        /** @var CourierEvent */
        return Webhooks::constructWebhookEventV2($rawBody, $header, $secrets, $toleranceSeconds, $now);
    }
}
