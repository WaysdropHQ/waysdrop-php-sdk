<?php

// Made by contract/generate.php from the API contract. Do not edit: run `php contract/generate.php`.

declare(strict_types=1);

namespace Waysdrop\Courier;

/**
 * The calls of `CourierClient`, one for each operation of the API, under the operation's own
 * name: an error or a guide that says `getPickupCode` means that method.
 *
 * @phpstan-import-type AcceptJobRequest from CourierTypes
 * @phpstan-import-type AcceptJobResult from CourierTypes
 * @phpstan-import-type AddVehicleRequest from CourierTypes
 * @phpstan-import-type ArriveAtStopRequest from CourierTypes
 * @phpstan-import-type AssignJobRequest from CourierTypes
 * @phpstan-import-type CompleteStopRequest from CourierTypes
 * @phpstan-import-type CourierAccount from CourierTypes
 * @phpstan-import-type CourierRequestOptions from CourierTypes
 * @phpstan-import-type CourierWriteOptions from CourierTypes
 * @phpstan-import-type CreatePracticeJobRequest from CourierTypes
 * @phpstan-import-type DeclineJobRequest from CourierTypes
 * @phpstan-import-type DeclineJobResult from CourierTypes
 * @phpstan-import-type FailStopRequest from CourierTypes
 * @phpstan-import-type InviteRiderRequest from CourierTypes
 * @phpstan-import-type InvitedRider from CourierTypes
 * @phpstan-import-type Job from CourierTypes
 * @phpstan-import-type JobOrRequest from CourierTypes
 * @phpstan-import-type JobProgress from CourierTypes
 * @phpstan-import-type JobRequest from CourierTypes
 * @phpstan-import-type PickupCode from CourierTypes
 * @phpstan-import-type PlayPracticeEventRequest from CourierTypes
 * @phpstan-import-type PracticeEventList from CourierTypes
 * @phpstan-import-type Proof from CourierTypes
 * @phpstan-import-type RemovedRider from CourierTypes
 * @phpstan-import-type RemovedVehicle from CourierTypes
 * @phpstan-import-type Rider from CourierTypes
 * @phpstan-import-type RiderLocationsRequest from CourierTypes
 * @phpstan-import-type RiderLocationsResult from CourierTypes
 * @phpstan-import-type StartStopRequest from CourierTypes
 * @phpstan-import-type StopActionResult from CourierTypes
 * @phpstan-import-type UpdateRiderRequest from CourierTypes
 * @phpstan-import-type UpdateVehicleRequest from CourierTypes
 * @phpstan-import-type UploadProofRequest from CourierTypes
 * @phpstan-import-type UploadVehiclePhotoRequest from CourierTypes
 * @phpstan-import-type Vehicle from CourierTypes
 * @phpstan-import-type VehiclePhoto from CourierTypes
 * @phpstan-import-type VehicleTypeList from CourierTypes
 *
 * @internal use `CourierClient`
 */
trait CourierOperations
{
    /**
     * Check your key.
     *
     * Make this call first. It proves the key works and shows your company, what the key may do and the limits in force.
     *
     * **Permission:** none; any courier key.
     *
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return CourierAccount
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function getCourierAccount(array $options = []): array
    {
        /** @var CourierAccount */
        return $this->send('getCourierAccount', 'GET', '/me', $options);
    }

    /**
     * Requests your riders can take.
     *
     * Jobs waiting for an answer. Each is listed once, with the riders of yours who can take it (`offers`) and when each offer ends.
     *
     * Waysdrop chooses who is asked. A rider is asked only when they are `ACTIVE`, ride a vehicle that is `AVAILABLE`, keep job requests switched on in the app, and sent a position in the last 24 hours (`sendRiderLocations`). **An empty list usually means one of these is missing.**
     *
     * A request leaves the list when it is taken, declined, cancelled or out of time. Use the `job.requested` webhook to hear about new ones at once.
     *
     * **Permission:** `jobs:read`.
     *
     * **Errors to handle:** `INVALID_CURSOR`, `RIDER_NOT_FOUND`.
     *
     * @param array{riderId?: string, limit?: int, cursor?: string} $query
     *   - `riderId`: Only for this rider. Left out: all your riders.
     *   - `limit`: How many per page, 1 to 50. Default 20.
     *   - `cursor`: `page.nextCursor` of the page before. Leave it out for the first page. Keep the other filters the same. Anything we did not give answers `INVALID_CURSOR`.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return CourierList<JobRequest> `foreach` it for every item, page after page, or call `page()` for one page
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function listJobRequests(array $query = [], array $options = []): CourierList
    {
        /** @var CourierList<JobRequest> */
        return $this->list('listJobRequests', '/jobs/requests', $query, $options);
    }

    /**
     * Your jobs.
     *
     * Jobs your riders accepted, here or in the app: running ones by default, `state=PAST` for finished and cancelled ones.
     *
     * No customer details in lists. Call `getJob` for those.
     *
     * **Permission:** `jobs:read`.
     *
     * **Errors to handle:** `INVALID_CURSOR`, `RIDER_NOT_FOUND`.
     *
     * @param array{state?: 'ACTIVE'|'PAST', riderId?: string, limit?: int, cursor?: string} $query
     *   - `state`: `ACTIVE`: running jobs. `PAST`: finished and cancelled ones. Default `ACTIVE`.
     *   - `riderId`: Only for this rider. Left out: all your riders.
     *   - `limit`: How many per page, 1 to 50. Default 20.
     *   - `cursor`: `page.nextCursor` of the page before. Leave it out for the first page. Keep the other filters the same. Anything we did not give answers `INVALID_CURSOR`.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return CourierList<Job> `foreach` it for every item, page after page, or call `page()` for one page
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function listJobs(array $query = [], array $options = []): CourierList
    {
        /** @var CourierList<Job> */
        return $this->list('listJobs', '/jobs', $query, $options);
    }

    /**
     * One job, with the address and contacts.
     *
     * The only call that gives the customer's address and contact, and only while your company has the job. When it is over they are hidden again.
     *
     * If the id is a request you have not accepted, `data.object` is `job_request` and there is only the area. The answer is never cached.
     *
     * **Permission:** `jobs:read`.
     *
     * **Errors to handle:** `JOB_NOT_FOUND`.
     *
     * @param string $jobId The `id` of a request or job.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return JobOrRequest
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function getJob(string $jobId, array $options = []): array
    {
        /** @var JobOrRequest */
        return $this->send('getJob', 'GET', $this->path('/jobs/%s', $jobId), $options);
    }

    /**
     * Accept a request.
     *
     * Takes the job for one rider from the request's `offers`. The first stop is then on the way; you don't need to call anything for that. It also ends that rider's other requests: when none of your other riders can take one, you get `job.request_closed` for it.
     *
     * Next: call `getJob` for the address and contacts, and tell the rider. If `status` is `PENDING_PAYMENT`, the customer still has to pay (usually within 20 minutes): don't send the rider yet, and wait for `job.assigned`. If nobody pays in time, the request opens again; the second time, the job is cancelled. The rider who accepted can't accept this job again, not even at a higher price. Another rider of yours can, while `getJob` lists them in `offers`. If it answers `JOB_NOT_FOUND`, none of your riders can.
     *
     * **Permission:** `jobs:respond`.
     *
     * **Errors to handle:** `ALREADY_ASSIGNED`, `OFFER_NOT_FOUND`, `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`.
     *
     * @param string $jobId The `id` of a request or job.
     * @param AcceptJobRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `riderId` (required): A rider from the request's `offers`.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return AcceptJobResult
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function acceptJob(string $jobId, array $body, array $options = []): array
    {
        /** @var AcceptJobResult */
        return $this->send('acceptJob', 'POST', $this->path('/jobs/%s/accept', $jobId), $options, json: $body);
    }

    /**
     * Decline a request.
     *
     * Ends the offers of the riders you name; your other riders keep theirs. A rider who declined is not asked again unless the price goes up. Declining twice is fine.
     *
     * If one of the riders has no offer and never had one, nobody is declined and you get `OFFER_NOT_FOUND`.
     *
     * **Permission:** `jobs:respond`.
     *
     * **Errors to handle:** `OFFER_NOT_FOUND`, `RIDER_NOT_FOUND`.
     *
     * @param string $jobId The `id` of a request or job.
     * @param DeclineJobRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `riderIds` (required): Riders from the request's `offers`. Name all of them to refuse for the company.
     *   - `reason` (optional): Why. Optional.
     *   - `note` (optional): More about it, for Waysdrop staff. Optional.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return DeclineJobResult
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function declineJob(string $jobId, array $body, array $options = []): array
    {
        /** @var DeclineJobResult */
        return $this->send('declineJob', 'POST', $this->path('/jobs/%s/decline', $jobId), $options, json: $body);
    }

    /**
     * Give the job to another of your riders.
     *
     * Only when you change your mind: `acceptJob` already chose the first rider. It works while the job is `PACKAGE_ASSIGNED`. After collection the riders hand it over in the app.
     *
     * The new rider must be free and able to take the job, with a position from the last 24 hours (`sendRiderLocations`), else `RIDER_NOT_ELIGIBLE` with `NO_LOCATION` or `LOCATION_STALE`. The old rider's pickup code stops working at once, so ask for a new one with `getPickupCode`. The customer is told who comes. Your pay stays the same.
     *
     * `JOB_RIDER_CHANGED` names the rider who has the job now in `details.riderId`. When the job changed during your call, `riderId` can be missing: read the job again.
     *
     * **Permission:** `jobs:respond`.
     *
     * **Errors to handle:** `JOB_ALREADY_COLLECTED`, `JOB_NOT_ACTIVE`, `JOB_NOT_FOUND`, `JOB_RIDER_CHANGED`, `ON_SORTING_ROUTE`, `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`, `TRANSFER_IN_PROGRESS`.
     *
     * @param string $jobId The `id` of a request or job.
     * @param AssignJobRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `riderId` (required): The rider who gets the job.
     *   - `expectedRiderId` (required): The rider who has it now (the job's `riderId`). If that changed, nothing moves and you get 409 `JOB_RIDER_CHANGED`.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return JobProgress
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function assignJob(string $jobId, array $body, array $options = []): array
    {
        /** @var JobProgress */
        return $this->send('assignJob', 'POST', $this->path('/jobs/%s/assign', $jobId), $options, json: $body);
    }

    /**
     * The rider is on the way.
     *
     * You rarely need this. Waysdrop does it when a job is accepted and when a stop is finished, so the stop in `nextStopId` is normally `EN_ROUTE` already. Calling it then changes nothing and answers normally.
     *
     * Use it when the stop's `actions` contain `START`.
     *
     * **Permission:** `jobs:run`.
     *
     * **Errors to handle:** `ON_SORTING_ROUTE`, `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`, `STOP_NOT_FOUND`, `STOP_OUT_OF_ORDER`, `STOP_TRANSITION_CONFLICT`, `TRANSFER_IN_PROGRESS`.
     *
     * @param string $stopId The `id` of one of the job's `stops`.
     * @param StartStopRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `riderId` (required): The rider this is about. Required: we never guess it from the key.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return StopActionResult
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function startStop(string $stopId, array $body, array $options = []): array
    {
        /** @var StopActionResult */
        return $this->send('startStop', 'POST', $this->path('/stops/%s/on-the-way', $stopId), $options, json: $body);
    }

    /**
     * The rider arrived.
     *
     * Send where the rider is now. They must be within 300 metres of the stop. If the phone is unsure, up to 100 metres of `accuracyM` count in their favour. Calling it again when they already arrived is fine.
     *
     * Next: at a pickup, `getPickupCode`. At a drop-off, `completeStop`.
     *
     * **Permission:** `jobs:run`.
     *
     * **Errors to handle:** `ON_SORTING_ROUTE`, `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`, `STOPS_INVALID_INPUT`, `STOP_NOT_FOUND`, `STOP_OUT_OF_ORDER`, `STOP_TRANSITION_CONFLICT`, `TOO_FAR_FROM_STOP`, `TRANSFER_IN_PROGRESS`.
     *
     * @param string $stopId The `id` of one of the job's `stops`.
     * @param ArriveAtStopRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `riderId` (required): The rider this is about. Required: we never guess it from the key.
     *   - `location` (required): Where they are now.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return StopActionResult
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function arriveAtStop(string $stopId, array $body, array $options = []): array
    {
        /** @var StopActionResult */
        return $this->send('arriveAtStop', 'POST', $this->path('/stops/%s/arrive', $stopId), $options, json: $body);
    }

    /**
     * The code the rider shows at a pickup.
     *
     * At a pickup the **rider shows** a code, and the person handing over scans or types it on their side. That finishes the pickup. You send nothing: wait for the `job.changed` webhook, or read `listJobs` every 5 seconds until the stop is `COMPLETED` (one read covers all your running jobs). Don't loop on `getJob`: each read with customer details counts against `jobDetailReadsPerDay`. In a practice job, play `sender_confirms_pickup`.
     *
     * Show it on that rider's screen only. Don't store it, log it or send it to the sender. The answer is never cached. The first call may also send the pickup contact their link to confirm.
     *
     * A stop that is not a pickup is `STOP_NOT_FOUND`.
     *
     * A job on a sorting route has no code here: `QR_NOT_COLLECTABLE` with reason `NOT_READY`. Waiting doesn't change that. `getJob` shows `appOnly: SORTING_ROUTE`, and the rider runs the job in the Waysdrop app.
     *
     * **Permission:** `jobs:run`.
     *
     * **Errors to handle:** `QR_NOT_COLLECTABLE`, `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`, `STOP_NOT_FOUND`.
     *
     * @param string $stopId The `id` of one of the job's `stops`.
     * @param array{riderId: string} $query
     *   - `riderId`: The rider who has the job and will show the code.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return PickupCode
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function getPickupCode(string $stopId, array $query, array $options = []): array
    {
        /** @var PickupCode */
        return $this->send('getPickupCode', 'GET', $this->path('/stops/%s/pickup-code', $stopId), $options, query: $query);
    }

    /**
     * Upload a photo or signature.
     *
     * One image for one stop, as `multipart/form-data`. Then send its `id` in `proofIds` of `completeStop`, within 24 hours. It works once, for that stop and rider.
     *
     * The image is private, and place data inside the file is removed. Up to 5 unused proofs per stop.
     *
     * **Permission:** `jobs:run`.
     *
     * **Errors to handle:** `PROOF_LIMIT_REACHED`, `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`, `STOP_NOT_FOUND`, `UPLOAD_HEIC_UNSUPPORTED`, `UPLOAD_NOT_AN_IMAGE`, `UPLOAD_TOO_LARGE`.
     *
     * @param UploadProofRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `riderId` (required): The rider this is about. Required: we never guess it from the key.
     *   - `stopId` (required): The stop it proves.
     *   - `kind` (required): What the image is.
     *   - `file` (required): The image: JPG, PNG, WebP or AVIF, up to 9 MB.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return Proof
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function uploadProof(array $body, array $options = []): array
    {
        /** @var Proof */
        return $this->send('uploadProof', 'POST', '/proofs', $options, form: $body);
    }

    /**
     * Finish a stop.
     *
     * **At a drop-off or return:** with `codeRequired: true`, ask the receiver for their 4-digit code and send it in `code`. A photo, signature and the receiver's name can go with it; they never replace the code. With `codeRequired: false`, send no code.
     *
     * **At a pickup:** with `codeRequired: true` you don't call this; the sender confirms the rider's code (`getPickupCode`). Only if nobody there can, send one `PHOTO` proof and `photoFallback`: the pickup goes ahead and Waysdrop staff look at it later. With `codeRequired: false`, call this with just the location.
     *
     * The rider must be at the stop, as for `arriveAtStop`. Wrong codes are counted per stop, here and in the app together: after 5 the stop is locked for a while and the receiver gets a new code. Finishing a finished stop is fine.
     *
     * Next: `job.nextStopId`. Null means the job is over.
     *
     * **Permission:** `jobs:run`.
     *
     * **Errors to handle:** `CODE_INVALID`, `CODE_LOCKED`, `CODE_UNAVAILABLE`, `COLLECTION_CONFIRM_REQUIRED`, `ON_SORTING_ROUTE`, `POD_UNPAID`, `PROOF_NOT_FOUND`, `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`, `STOPS_INVALID_INPUT`, `STOP_NOT_FOUND`, `STOP_OUT_OF_ORDER`, `STOP_TRANSITION_CONFLICT`, `TOO_FAR_FROM_STOP`, `TRANSFER_IN_PROGRESS`.
     *
     * @param string $stopId The `id` of one of the job's `stops`.
     * @param CompleteStopRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `riderId` (required): The rider this is about. Required: we never guess it from the key.
     *   - `location` (required): Where the rider is now.
     *   - `code` (optional): The receiver's 4 digits. Required at a drop-off or return with `codeRequired: true`. Do not send it at a pickup. Keep it as text: `0482` is a real code.
     *   - `proofIds` (optional): Up to one photo and one signature from `uploadProof`. Optional, except with `photoFallback` (one photo).
     *   - `receiverName` (optional): Who took it. Optional. Drop-offs and returns only.
     *   - `photoFallback` (optional): Only at a pickup, when nobody can confirm the code.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return StopActionResult
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function completeStop(string $stopId, array $body, array $options = []): array
    {
        /** @var StopActionResult */
        return $this->send('completeStop', 'POST', $this->path('/stops/%s/complete', $stopId), $options, json: $body);
    }

    /**
     * The stop could not be done.
     *
     * **At a drop-off** the rider must have arrived, still be there and have waited 5 minutes (no wait for `UNSAFE`). The location you send must be under 2 minutes old. `details.refusal` (`StopFailRefusal`) says what is missing.
     *
     * **At a pickup** the rider can report it before or after arriving; `RECIPIENT_UNREACHABLE` only after.
     *
     * **A last wait of 10 minutes** starts for `RECIPIENT_UNREACHABLE`, and for a pickup where the rider had arrived (except `UNSAFE`). The stop then has `graceEndsAt` (see `getJob`), and stays `ARRIVED`. Until that time it can still be completed; after it, it fails by itself and you get `job.changed`. Reporting it again during the wait is `STOP_TRANSITION_CONFLICT` with `details.graceEndsAt`.
     *
     * A failed drop-off adds a `RETURN` stop: take the goods back. A failed pickup skips the drop-offs that needed it, and ends the job (`CANCELLED`) when nothing is left. A return can't fail: contact support.
     *
     * **Pay for a failed stop.** The trip can still earn pay: to a failed pickup, and to a failed drop-off and back. If only your API calls said where the rider was, and the rider's own Waysdrop app did not, staff check the trip before we pay it. We can also check other trips to a pickup. While they check, `tripPay` is null and `tripPayReview` is:
     * ```
     * { "status": "UNDER_REVIEW", "amount": { "amountMinor": "50000", "currency": "NGN" } }
     * ```
     * You see it in this answer when the stop fails at once, and always on the stop in `getJob`, also after the job is over. You need to do nothing: `job.changed` comes when it is `APPROVED` (paid, and `tripPay` is filled in) or `REJECTED` (not paid). This check is not needed when the rider had the Waysdrop app open at the stop, both on arriving and when it failed.
     *
     * A failed drop-off that waits still adds its `RETURN` stop at once: take the goods back as usual. Until staff approve, the job's `pay` leaves out the whole trip to that drop-off and back. A job that ends first is paid without it, and an approval pays it on its own.
     *
     * **Permission:** `jobs:run`.
     *
     * **Errors to handle:** `ON_SORTING_ROUTE`, `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`, `STOPS_INVALID_INPUT`, `STOP_NOT_FOUND`, `STOP_OUT_OF_ORDER`, `STOP_TRANSITION_CONFLICT`, `TOO_FAR_FROM_STOP`, `TRANSFER_IN_PROGRESS`.
     *
     * @param string $stopId The `id` of one of the job's `stops`.
     * @param FailStopRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `riderId` (required): The rider this is about. Required: we never guess it from the key.
     *   - `location` (required): Where the rider is now.
     *   - `reason` (required): What happened.
     *   - `note` (optional): More about it. Optional.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return StopActionResult
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function failStop(string $stopId, array $body, array $options = []): array
    {
        /** @var StopActionResult */
        return $this->send('failStop', 'POST', $this->path('/stops/%s/fail', $stopId), $options, json: $body);
    }

    /**
     * Make a practice job.
     *
     * Makes a request that the two invented riders can take, and your own practice riders who are ready (see Riders in practice). It rings nobody and moves no money. Next: `listJobRequests`.
     *
     * 50 a day. Practice jobs are deleted after 7 days.
     *
     * **Permission:** `jobs:respond`.
     *
     * **Errors to handle:** `TEST_KEY_REQUIRED`.
     *
     * @param CreatePracticeJobRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `scenario` (required): What happens in it.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return JobProgress
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function createPracticeJob(array $body, array $options = []): array
    {
        /** @var JobProgress */
        return $this->send('createPracticeJob', 'POST', '/practice/jobs', $options, json: $body);
    }

    /**
     * Play the other side.
     *
     * Does what a sender, receiver, customer or another courier would do. Then see the answers and webhooks your system gets.
     *
     * **Permission:** `jobs:respond`.
     *
     * **Errors to handle:** `JOB_NOT_FOUND`, `PRACTICE_EVENT_NOT_POSSIBLE`, `TEST_KEY_REQUIRED`.
     *
     * @param string $jobId The `id` of a request or job.
     * @param PlayPracticeEventRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `event` (required): Who does what.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return JobProgress
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function playPracticeEvent(string $jobId, array $body, array $options = []): array
    {
        /** @var JobProgress */
        return $this->send('playPracticeEvent', 'POST', $this->path('/practice/jobs/%s/events', $jobId), $options, json: $body);
    }

    /**
     * See your practice events.
     *
     * The same bodies a webhook address gets, so you can learn them before you have one. They cover practice jobs, riders and vehicles of the last 7 days.
     *
     * **Permission:** `jobs:read`.
     *
     * **Errors to handle:** `TEST_KEY_REQUIRED`.
     *
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return PracticeEventList
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function listPracticeEvents(array $options = []): array
    {
        /** @var PracticeEventList */
        return $this->send('listPracticeEvents', 'GET', '/practice/events', $options);
    }

    /**
     * Your riders.
     *
     * Active riders by default, the owner included. Use `status=PENDING` for open invitations.
     *
     * **Permission:** `riders:manage`.
     *
     * **Errors to handle:** `INVALID_CURSOR`.
     *
     * @param array{status?: 'PENDING'|'ACTIVE'|'DECLINED'|'EXPIRED', limit?: int, cursor?: string} $query
     *   - `status`: Only riders with this status. Default `ACTIVE`.
     *   - `limit`: How many per page, 1 to 50. Default 20.
     *   - `cursor`: `page.nextCursor` of the page before. Leave it out for the first page. Keep the other filters the same. Anything we did not give answers `INVALID_CURSOR`.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return CourierList<Rider> `foreach` it for every item, page after page, or call `page()` for one page
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function listRiders(array $query = [], array $options = []): CourierList
    {
        /** @var CourierList<Rider> */
        return $this->list('listRiders', '/riders', $query, $options);
    }

    /**
     * Invite a rider.
     *
     * The rider must accept in the Waysdrop app within 7 days. Until then `id` is null and they get no jobs.
     *
     * They need a Waysdrop courier profile, a verified identity, the invited phone or email verified, and no vehicle of their own. If they have no account yet, ask them to make one with that phone or email. `rider.updated` tells you their answer: match it by `invitationId`.
     *
     * `notice` says whether we tell them. If not, tell them yourself. It never tells whether the phone or email has a Waysdrop account.
     *
     * Inviting the same phone or email again replaces the earlier invitation. Riders get the normal rider permissions; only the owner can change those, in Waysdrop.
     *
     * **Permission:** `riders:manage`.
     *
     * **Errors to handle:** `RIDER_ALREADY_ON_TEAM`, `RIDER_CONTACT_REQUIRED`, `RIDER_IS_OWNER`.
     *
     * @param InviteRiderRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `name` (required): Their name, for your list.
     *   - `phone` (optional): With country code. They must have verified this number on Waysdrop.
     *   - `email` (optional): They must have verified this address on Waysdrop.
     *   - `title` (optional): Job title. Left out: `Employee`.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return InvitedRider
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function inviteRider(array $body, array $options = []): array
    {
        /** @var InvitedRider */
        return $this->send('inviteRider', 'POST', '/riders', $options, json: $body);
    }

    /**
     * One rider.
     *
     * By rider id, or by `invitationId`: before they accept you get the open invitation, after it the rider, with their `id`.
     *
     * **Permission:** `riders:manage`.
     *
     * **Errors to handle:** `RIDER_NOT_FOUND`.
     *
     * @param string $riderId The rider's `id`, or the `invitationId`. To read a rider, the `invitationId` also works after they accept; to withdraw, only while the invitation is open.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return Rider
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function getRider(string $riderId, array $options = []): array
    {
        /** @var Rider */
        return $this->send('getRider', 'GET', $this->path('/riders/%s', $riderId), $options);
    }

    /**
     * Change a rider's job title.
     *
     * Only the title can change. Name, phone and photo belong to the rider. To give them a vehicle, use `updateVehicle`. An invitation cannot be changed: send a new one.
     *
     * **Permission:** `riders:manage`.
     *
     * **Errors to handle:** `RIDER_IS_OWNER`, `RIDER_NOT_FOUND`.
     *
     * @param string $riderId The rider's `id`, or the `invitationId`. To read a rider, the `invitationId` also works after they accept; to withdraw, only while the invitation is open.
     * @param UpdateRiderRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `title` (required): New job title.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return Rider
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function updateRider(string $riderId, array $body, array $options = []): array
    {
        /** @var Rider */
        return $this->send('updateRider', 'PATCH', $this->path('/riders/%s', $riderId), $options, json: $body);
    }

    /**
     * Remove a rider or withdraw an invitation.
     *
     * Their vehicle becomes free. Past jobs stay in your lists. To withdraw an invitation, send its `invitationId`.
     *
     * **Permission:** `riders:manage`.
     *
     * **Errors to handle:** `RIDER_HAS_ACTIVE_JOB`, `RIDER_IS_OWNER`, `RIDER_NOT_FOUND`.
     *
     * @param string $riderId The rider's `id`, or the `invitationId`. To read a rider, the `invitationId` also works after they accept; to withdraw, only while the invitation is open.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return RemovedRider
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function removeRider(string $riderId, array $options = []): array
    {
        /** @var RemovedRider */
        return $this->send('removeRider', 'DELETE', $this->path('/riders/%s', $riderId), $options);
    }

    /**
     * Send your riders' positions.
     *
     * Up to 100 riders in one call. Send about every 10 seconds for a rider on a job, and every minute for a free one. Without positions your riders get no requests, so send them even when nobody has a job.
     *
     * Each entry is judged alone, so one bad rider does not stop the others. Send what the phone measured and never make a position up.
     *
     * The rider's own phone wins: if their Waysdrop app sent a position in the last 60 seconds, yours is not used (`PHONE_USED`). That is normal; keep sending. No `Idempotency-Key` here: sending a position twice does no harm.
     *
     * **Permission:** `location:write`.
     *
     * @param RiderLocationsRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `locations` (required): 1 to 100 entries, each rider once.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return RiderLocationsResult
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function sendRiderLocations(array $body, array $options = []): array
    {
        /** @var RiderLocationsResult */
        return $this->send('sendRiderLocations', 'POST', '/riders/locations', $options, json: $body, keyed: false);
    }

    /**
     * Your vehicles.
     *
     * Every vehicle of your company, with who rides it.
     *
     * **Permission:** `vehicles:manage`.
     *
     * **Errors to handle:** `INVALID_CURSOR`, `RIDER_NOT_FOUND`.
     *
     * @param array{riderId?: string, limit?: int, cursor?: string} $query
     *   - `riderId`: Only for this rider. Left out: all your riders.
     *   - `limit`: How many per page, 1 to 50. Default 20.
     *   - `cursor`: `page.nextCursor` of the page before. Leave it out for the first page. Keep the other filters the same. Anything we did not give answers `INVALID_CURSOR`.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return CourierList<Vehicle> `foreach` it for every item, page after page, or call `page()` for one page
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function listVehicles(array $query = [], array $options = []): CourierList
    {
        /** @var CourierList<Vehicle> */
        return $this->list('listVehicles', '/vehicles', $query, $options);
    }

    /**
     * Add a vehicle.
     *
     * 1. `listVehicleTypes` for the type's id.
     * 2. `uploadVehiclePhoto` for the `imageUrl`.
     * 3. Call this. The vehicle is ready at once, as in the app.
     * 4. Give it to a rider with `updateVehicle`. With `status: AVAILABLE` it can get jobs straight away.
     *
     * Waysdrop staff can block a vehicle later: `approval` is then `UNVERIFIED`, and it gets no new jobs until they allow it again.
     *
     * Papers (insurance, licences) are added in the app for now.
     *
     * **Permission:** `vehicles:manage`.
     *
     * **Errors to handle:** `VEHICLE_ALREADY_EXISTS`, `VEHICLE_PHOTO_NOT_FOUND`, `VEHICLE_TYPE_NOT_FOUND`.
     *
     * @param AddVehicleRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `typeId` (required): From `listVehicleTypes`.
     *   - `registrationNumber` (optional): Number plate.
     *   - `vin` (optional): Chassis number.
     *   - `make` (optional): Maker.
     *   - `model` (optional): Model.
     *   - `year` (required): Year made, 4 digits.
     *   - `colour` (optional): Colour.
     *   - `imageUrl` (required): A photo: the `imageUrl` from `uploadVehiclePhoto`.
     *   - `status` (required): Whether it can work.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return Vehicle
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function addVehicle(array $body, array $options = []): array
    {
        /** @var Vehicle */
        return $this->send('addVehicle', 'POST', '/vehicles', $options, json: $body);
    }

    /**
     * The kinds of vehicle.
     *
     * The list seldom changes, so you can keep it for a day.
     *
     * **Permission:** `vehicles:manage`.
     *
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return VehicleTypeList
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function listVehicleTypes(array $options = []): array
    {
        /** @var VehicleTypeList */
        return $this->send('listVehicleTypes', 'GET', '/vehicle-types', $options);
    }

    /**
     * Upload a photo of a vehicle.
     *
     * One photo, as `multipart/form-data`. Use the answer in `addVehicle` or `updateVehicle`. This photo is public: no people or papers in it.
     *
     * **Permission:** `vehicles:manage`.
     *
     * **Errors to handle:** `UPLOAD_HEIC_UNSUPPORTED`, `UPLOAD_NOT_AN_IMAGE`, `UPLOAD_TOO_LARGE`.
     *
     * @param UploadVehiclePhotoRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `file` (required): The photo: JPG, PNG, WebP or AVIF, up to 9 MB.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return VehiclePhoto
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function uploadVehiclePhoto(array $body, array $options = []): array
    {
        /** @var VehiclePhoto */
        return $this->send('uploadVehiclePhoto', 'POST', '/vehicle-photos', $options, form: $body);
    }

    /**
     * One vehicle.
     *
     * A vehicle of your company.
     *
     * **Permission:** `vehicles:manage`.
     *
     * **Errors to handle:** `VEHICLE_NOT_FOUND`.
     *
     * @param string $vehicleId The vehicle's `id`.
     * @param CourierRequestOptions $options `timeout` (seconds), `correlationId`, `shouldStop`
     * @return Vehicle
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function getVehicle(string $vehicleId, array $options = []): array
    {
        /** @var Vehicle */
        return $this->send('getVehicle', 'GET', $this->path('/vehicles/%s', $vehicleId), $options);
    }

    /**
     * Change a vehicle or its rider.
     *
     * Send only what changes. `riderId` gives it to a rider, null takes it back. Its rider and status can't change while it is on a job. The type can't change: remove it and add the right one. The change counts at once.
     *
     * **Permission:** `vehicles:manage`.
     *
     * **Errors to handle:** `RIDER_NOT_ELIGIBLE`, `RIDER_NOT_FOUND`, `VEHICLE_ALREADY_EXISTS`, `VEHICLE_NOT_FOUND`, `VEHICLE_ON_ACTIVE_JOB`, `VEHICLE_PHOTO_NOT_FOUND`.
     *
     * @param string $vehicleId The vehicle's `id`.
     * @param UpdateVehicleRequest $body The fields, as the API names them. Leave out what you don't send.
     *   - `registrationNumber` (optional): Number plate.
     *   - `vin` (optional): Chassis number.
     *   - `make` (optional): Maker.
     *   - `model` (optional): Model.
     *   - `year` (optional): Year made, 4 digits.
     *   - `colour` (optional): Colour.
     *   - `imageUrl` (optional): A photo: the `imageUrl` from `uploadVehiclePhoto`.
     *   - `status` (optional): Whether it can work.
     *   - `riderId` (optional): Who rides it. Null takes it back from its rider.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return Vehicle
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function updateVehicle(string $vehicleId, array $body, array $options = []): array
    {
        /** @var Vehicle */
        return $this->send('updateVehicle', 'PATCH', $this->path('/vehicles/%s', $vehicleId), $options, json: $body);
    }

    /**
     * Remove a vehicle.
     *
     * Its rider gets no more jobs with it. Past jobs stay.
     *
     * **Permission:** `vehicles:manage`.
     *
     * **Errors to handle:** `VEHICLE_NOT_FOUND`, `VEHICLE_ON_ACTIVE_JOB`.
     *
     * @param string $vehicleId The vehicle's `id`.
     * @param CourierWriteOptions $options `idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`
     * @return RemovedVehicle
     * @throws CourierError when the call does not work
     * @throws \InvalidArgumentException for a wrong argument (nothing is sent)
     */
    public function removeVehicle(string $vehicleId, array $options = []): array
    {
        /** @var RemovedVehicle */
        return $this->send('removeVehicle', 'DELETE', $this->path('/vehicles/%s', $vehicleId), $options);
    }
}
