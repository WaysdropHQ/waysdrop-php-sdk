<?php

// Made by contract/generate.php from the API contract. Do not edit: run `php contract/generate.php`.

declare(strict_types=1);

namespace Waysdrop\Courier;

/** Constants of the Courier API contract. Use `CourierError::CODES` and `CourierWebhooks::EVENT_TYPES`. */
final class CourierContract
{
    /** The ten event types Waysdrop sends a courier company, `ping` included. */
    public const EVENT_TYPES = [
        'job.requested',
        'job.request_closed',
        'job.assigned',
        'job.unassigned',
        'job.changed',
        'job.cancelled',
        'job.completed',
        'rider.updated',
        'vehicle.updated',
        'ping',
    ];

    /** Every error code of the Courier API: its HTTP status, what it means and what to do. New codes can appear. */
    public const ERROR_CODES = [
        'ALREADY_ASSIGNED' => [
            'status' => 409,
            'meaning' => 'Someone else was first.',
            'todo' => 'Drop the request. With `details.reason`: `PAYMENT_PENDING` means another courier accepted and the customer is paying, so it may open again; `UNPAID` means the request changed, so read it again. Null: it is gone.',
        ],
        'API_KEY_EXPIRED' => [
            'status' => 401,
            'meaning' => 'The key is past its end date.',
            'todo' => 'Make a new one.',
        ],
        'API_KEY_INVALID' => [
            'status' => 401,
            'meaning' => 'We do not know this key.',
            'todo' => 'Check it, or make a new one.',
        ],
        'API_KEY_IN_URL' => [
            'status' => 401,
            'meaning' => 'The key was in the web address, where servers and browsers save it.',
            'todo' => 'Replace the key, then send the new one in the header.',
        ],
        'API_KEY_IP_NOT_ALLOWED' => [
            'status' => 403,
            'meaning' => 'The call came from an address that is not on the key\'s list.',
            'todo' => 'The owner adds the address, or removes the list.',
        ],
        'API_KEY_MALFORMED' => [
            'status' => 401,
            'meaning' => 'This is not a whole key: cut short, or with a space in it.',
            'todo' => 'Copy it again. `details` has both lengths.',
        ],
        'API_KEY_MISSING' => [
            'status' => 401,
            'meaning' => 'No key was sent.',
            'todo' => 'Send it in the `api-key` header.',
        ],
        'API_KEY_REVOKED' => [
            'status' => 401,
            'meaning' => 'The key was switched off for good.',
            'todo' => 'Make a new one.',
        ],
        'API_KEY_SCOPE_REQUIRED' => [
            'status' => 403,
            'meaning' => 'The key lacks the permission named in `x-scope`.',
            'todo' => 'Ask the owner to add `details.scope` to the key on the courier website, under API.',
        ],
        'API_KEY_WRONG_ENVIRONMENT' => [
            'status' => 401,
            'meaning' => 'The key was made for another Waysdrop system.',
            'todo' => 'Check the address and the key.',
        ],
        'API_KEY_WRONG_HEADER' => [
            'status' => 401,
            'meaning' => 'The key was sent in `Authorization`.',
            'todo' => 'Move it to the `api-key` header.',
        ],
        'API_KEY_WRONG_TYPE' => [
            'status' => 401,
            'meaning' => 'This is a merchant key (`wsp_`).',
            'todo' => 'Make a courier key on the courier website.',
        ],
        'CODE_INVALID' => [
            'status' => 422,
            'meaning' => 'The code is missing or wrong.',
            'todo' => 'Ask the receiver again. `details.attemptsLeft` tries are left (null when no code was sent).',
        ],
        'CODE_LOCKED' => [
            'status' => 423,
            'meaning' => 'Too many wrong codes for this stop.',
            'todo' => 'Wait `details.retryAfterSeconds` seconds, then ask the receiver for their newest code.',
        ],
        'CODE_UNAVAILABLE' => [
            'status' => 409,
            'meaning' => 'The receiver had no working code, so a new one was just sent.',
            'todo' => 'Ask the receiver for the new code and send it. Don\'t send the same code again.',
        ],
        'COLLECTION_CONFIRM_REQUIRED' => [
            'status' => 409,
            'meaning' => 'This pickup is finished by the sender confirming the rider\'s code, not by this call.',
            'todo' => 'Show the code from `getPickupCode`, or send `photoFallback` if nobody can confirm.',
        ],
        'COMPANY_NOT_ACTIVE' => [
            'status' => 403,
            'meaning' => 'The company is paused, suspended, closed or, for a live key, no longer verified.',
            'todo' => 'The owner must contact Waysdrop support.',
        ],
        'IDEMPOTENCY_KEY_INVALID' => [
            'status' => 400,
            'meaning' => 'The `Idempotency-Key` has a wrong format.',
            'todo' => 'Use 1 to 255 letters, digits, `_`, `.`, `:` or `-`. A UUID is best.',
        ],
        'IDEMPOTENCY_KEY_REQUIRED' => [
            'status' => 400,
            'meaning' => 'The `Idempotency-Key` header is missing.',
            'todo' => 'Add it, with a new value for each action.',
        ],
        'IDEMPOTENCY_KEY_REUSED' => [
            'status' => 409,
            'meaning' => 'This key was used for a different request.',
            'todo' => 'Use a new key for a new action.',
        ],
        'IDEMPOTENCY_REQUEST_IN_PROGRESS' => [
            'status' => 409,
            'meaning' => 'The first call with this key is still running.',
            'todo' => 'Wait for `Retry-After`, then send the same request with the same key.',
        ],
        'IDEMPOTENCY_RESPONSE_UNAVAILABLE' => [
            'status' => 409,
            'meaning' => 'The action was done, but its answer was not kept.',
            'todo' => 'Read the job, rider or vehicle. Do not send the action again.',
        ],
        'INTERNAL_ERROR' => [
            'status' => 500,
            'meaning' => 'Something broke on our side.',
            'todo' => 'Try again with the same `Idempotency-Key`, more slowly each time. If it stays, send us the `correlationId`.',
        ],
        'INVALID_CURSOR' => [
            'status' => 400,
            'meaning' => 'The `cursor` is not one we gave for this list.',
            'todo' => 'Start again without a cursor.',
        ],
        'JOB_ALREADY_COLLECTED' => [
            'status' => 409,
            'meaning' => 'A package was already collected.',
            'todo' => 'The riders hand the job over in the Waysdrop app.',
        ],
        'JOB_NOT_ACTIVE' => [
            'status' => 409,
            'meaning' => 'The job is over.',
            'todo' => 'Nothing to do.',
        ],
        'JOB_NOT_FOUND' => [
            'status' => 404,
            'meaning' => 'No request or job of yours has this id.',
            'todo' => 'Check the id. The request may have ended, or the job may have left your company.',
        ],
        'JOB_RIDER_CHANGED' => [
            'status' => 409,
            'meaning' => 'Another rider has the job now.',
            'todo' => 'Read the job, then decide again. `details.riderId` has it now.',
        ],
        'OFFER_NOT_FOUND' => [
            'status' => 404,
            'meaning' => 'This rider has no open offer on the job.',
            'todo' => 'Read the request again: another rider may have one. `details.reason` can be `COURIER_BUSY` (has a job) or `COURIER_UNAVAILABLE` (cannot take jobs now).',
        ],
        'ON_SORTING_ROUTE' => [
            'status' => 409,
            'meaning' => 'The job goes through a sorting centre.',
            'todo' => 'Run it in the Waysdrop app.',
        ],
        'POD_UNPAID' => [
            'status' => 409,
            'meaning' => 'The receiver has not paid yet.',
            'todo' => 'Ask them to pay with their own link. Try again when `collect.status` is `PAID`.',
        ],
        'PRACTICE_EVENT_NOT_POSSIBLE' => [
            'status' => 409,
            'meaning' => 'This cannot happen to the practice job in its current state.',
            'todo' => 'Read the job, then choose an event that fits.',
        ],
        'PROOF_LIMIT_REACHED' => [
            'status' => 409,
            'meaning' => 'This stop already has 5 unused proofs.',
            'todo' => 'Use the ones you have, or wait until they expire.',
        ],
        'PROOF_NOT_FOUND' => [
            'status' => 404,
            'meaning' => 'A proof is unknown, used, older than 24 hours, or for another stop or rider.',
            'todo' => 'Upload it again with `uploadProof`.',
        ],
        'QR_NOT_COLLECTABLE' => [
            'status' => 409,
            'meaning' => 'There is no code to show now.',
            'todo' => 'See `details.reason`: `NOT_ARRIVED` (arrive first), `NOT_READY` (wait), `ALREADY_COLLECTED` or `FINISHED` (read the job), `NO_PROOF_NEEDED` (call `completeStop`).',
        ],
        'RATE_LIMITED' => [
            'status' => 429,
            'meaning' => 'Too many calls. `details.limit` names the limit.',
            'todo' => 'Wait `Retry-After` seconds, then double the wait each time it happens again.',
        ],
        'RIDER_ALREADY_ON_TEAM' => [
            'status' => 409,
            'meaning' => 'This rider is already on your team.',
            'todo' => 'Find them with `listRiders`.',
        ],
        'RIDER_CONTACT_REQUIRED' => [
            'status' => 400,
            'meaning' => 'No `phone` or `email` was sent.',
            'todo' => 'Send at least one.',
        ],
        'RIDER_HAS_ACTIVE_JOB' => [
            'status' => 409,
            'meaning' => 'The rider has a job.',
            'todo' => 'Finish it, or move it with `assignJob`, then try again.',
        ],
        'RIDER_IS_OWNER' => [
            'status' => 409,
            'meaning' => 'This is the company owner.',
            'todo' => 'The owner cannot be invited, changed or removed.',
        ],
        'RIDER_NOT_ELIGIBLE' => [
            'status' => 422,
            'meaning' => 'This rider cannot take the job or vehicle.',
            'todo' => 'See `details.reason` (`RiderIneligibleReason`) and fix it, or choose another rider.',
        ],
        'RIDER_NOT_FOUND' => [
            'status' => 404,
            'meaning' => 'No rider of yours has this id.',
            'todo' => 'Use an `id` from `listRiders`. An invited rider has none until they accept.',
        ],
        'SECRET_KEY_IN_BROWSER' => [
            'status' => 403,
            'meaning' => 'The call came from a web page, where anyone can copy the key.',
            'todo' => 'Call from your server, and replace this key.',
        ],
        'SERVICE_BUSY' => [
            'status' => 503,
            'meaning' => 'We cannot take this call right now. Reads often still work; in maintenance nothing does.',
            'todo' => 'Wait `Retry-After` seconds, then send the same request again (with the same `Idempotency-Key`, on the calls that take one). Nothing was done.',
        ],
        'STOPS_INVALID_INPUT' => [
            'status' => 400,
            'meaning' => 'A value cannot be used here, for example an old `location.capturedAt`, or a `code` at a pickup.',
            'todo' => 'Fix the field in `details.field`.',
        ],
        'STOP_NOT_FOUND' => [
            'status' => 404,
            'meaning' => 'No such stop, or this rider does not have its job.',
            'todo' => 'Read the job: check `riderId` and the stop ids.',
        ],
        'STOP_OUT_OF_ORDER' => [
            'status' => 409,
            'meaning' => 'Another stop comes first.',
            'todo' => 'Work on the job\'s `nextStopId`.',
        ],
        'STOP_TRANSITION_CONFLICT' => [
            'status' => 409,
            'meaning' => 'The stop cannot do this in its current state.',
            'todo' => 'Read the job and look at the `actions` of the stop. `details.refusal`, `details.canFailAt` or `details.graceEndsAt` can say more.',
        ],
        'TEST_KEY_REQUIRED' => [
            'status' => 403,
            'meaning' => 'Practice calls need a test key.',
            'todo' => 'Use a key that starts with `wsc_test_`.',
        ],
        'TOO_FAR_FROM_STOP' => [
            'status' => 422,
            'meaning' => 'The rider is not at the stop, as far as we can tell.',
            'todo' => 'Send a fresh location when they are within 300 m. `details.reason`: `TOO_FAR` (`details.distanceM` says how far), or `NOT_USED` (we could not trust this location).',
        ],
        'TRANSFER_IN_PROGRESS' => [
            'status' => 409,
            'meaning' => 'The riders are handing the job over in the app.',
            'todo' => 'Wait until they finish or cancel it.',
        ],
        'UPLOAD_HEIC_UNSUPPORTED' => [
            'status' => 415,
            'meaning' => 'HEIC photos are not accepted.',
            'todo' => 'Convert the photo to JPG and send it again.',
        ],
        'UPLOAD_NOT_AN_IMAGE' => [
            'status' => 415,
            'meaning' => 'The file is not a JPG, PNG, WebP or AVIF image.',
            'todo' => 'Send a different file.',
        ],
        'UPLOAD_TOO_LARGE' => [
            'status' => 413,
            'meaning' => 'The file is over 9 MB.',
            'todo' => 'Make it smaller and send it again.',
        ],
        'VALIDATION_FAILED' => [
            'status' => 400,
            'meaning' => 'The request has a missing, wrong or unknown field.',
            'todo' => 'Fix each field listed in `details.errors`.',
        ],
        'VEHICLE_ALREADY_EXISTS' => [
            'status' => 409,
            'meaning' => 'A vehicle with this registration number or VIN is already on Waysdrop.',
            'todo' => 'Look for it with `listVehicles`. If it is not yours, contact support.',
        ],
        'VEHICLE_NOT_FOUND' => [
            'status' => 404,
            'meaning' => 'No vehicle of yours has this id.',
            'todo' => 'Use an `id` from `listVehicles`.',
        ],
        'VEHICLE_ON_ACTIVE_JOB' => [
            'status' => 409,
            'meaning' => 'The vehicle is on a job.',
            'todo' => 'Try again when the job is over, or move the job first.',
        ],
        'VEHICLE_PHOTO_NOT_FOUND' => [
            'status' => 422,
            'meaning' => '`imageUrl` is not an address we gave you.',
            'todo' => 'Upload the photo with `uploadVehiclePhoto` and use its `imageUrl`.',
        ],
        'VEHICLE_TYPE_NOT_FOUND' => [
            'status' => 404,
            'meaning' => 'Unknown `typeId`.',
            'todo' => 'Take one from `listVehicleTypes`.',
        ],
    ];
}
