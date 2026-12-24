<?php

// Made by contract/generate.php from the API contract. Do not edit: run `php contract/generate.php`.

declare(strict_types=1);

namespace Waysdrop\Courier;

/**
 * The shapes of the Courier API for PHPStan and editors, with the contract's own words.
 * Import one with `@phpstan-import-type Job from \Waysdrop\Courier\CourierTypes`.
 *
 * Values you receive are open (`'A'|'B'|string`): a newer API can send one this version does
 * not know, so always handle "something else". Values you send are closed. A field the API
 * sends as `null` is `T|null`. Money is `MoneyWire` (integer minor units in a string): never
 * turn it into a float.
 *
 * `CourierScope`: What a courier key may do. The owner ticks these when making the key.
 *
 * - `jobs:read`: read requests and jobs
 * - `jobs:respond`: accept, decline and choose the rider
 * - `jobs:run`: run stops, pickup codes and proofs
 * - `riders:manage`: read, invite, change and remove riders
 * - `vehicles:manage`: read, add, change and remove vehicles
 * - `location:write`: send riders' positions
 *
 * @phpstan-type CourierScope 'jobs:read'|'jobs:respond'|'jobs:run'|'riders:manage'|'vehicles:manage'|'location:write'
 *
 * `JobStatus`: Where a job is. New values can appear: treat an unknown one as running and read the job again later.
 *
 * - `ASSIGNING`: looking for a courier. Only on a `job_request`. Next: `PACKAGE_ASSIGNED`. Do: accept or decline
 * - `PACKAGE_ASSIGNED`: your rider has it, nothing collected yet. Next: `PACKAGE_COLLECTED` or `CANCELLED`. Do: go to the pickup. The only state in which `assignJob` works
 * - `PACKAGE_COLLECTED`: the rider has the goods. Next: `IN_TRANSIT` or a final state. Do: go to the next stop
 * - `IN_TRANSIT`: on the way to, at, or between drop-offs. Next: a final state. Do: run the stop in `nextStopId`
 * - `DELIVERED`: final. Everything was delivered
 * - `PARTIALLY_DELIVERED`: final. Some drop-offs were delivered, others were not
 * - `RETURNED`: final. Nothing was delivered and everything went back to the sender
 * - `CANCELLED`: final. The job was cancelled. Do: tell the rider to stop
 *
 * @phpstan-type JobStatus 'ASSIGNING'|'PACKAGE_ASSIGNED'|'PACKAGE_COLLECTED'|'IN_TRANSIT'|'DELIVERED'|'PARTIALLY_DELIVERED'|'RETURNED'|'CANCELLED'
 *
 * `StopKind`: What happens at a stop.
 *
 * - `PICKUP`: the rider collects packages
 * - `DROPOFF`: the rider delivers packages
 * - `RETURN`: packages go back to the sender. Added when a drop-off fails
 * - `HANDOVER`: packages change rider at a sorting centre. Only in the app
 *
 * @phpstan-type StopKind 'PICKUP'|'DROPOFF'|'RETURN'|'HANDOVER'
 *
 * `StopStatus`: Where a stop is.
 *
 * - `PENDING`: not started; an earlier stop comes first. Next: `EN_ROUTE`, `SKIPPED` or `CANCELLED`. Do: wait
 * - `EN_ROUTE`: the rider is on the way. Set by Waysdrop when the job is accepted or the stop before it ends. Next: `ARRIVED`, `COMPLETED`, `FAILED`, `SKIPPED` or `CANCELLED`. Do: call `arriveAtStop` when there
 * - `ARRIVED`: the rider is there. Next: `COMPLETED` or `FAILED`. Do: finish it
 * - `COMPLETED`: final. Done
 * - `FAILED`: final. It could not be done; `failedReason` says why
 * - `SKIPPED`: final. Not visited, because its packages were never collected
 * - `CANCELLED`: final. Removed with the job or by the sender
 *
 * @phpstan-type StopStatus 'PENDING'|'EN_ROUTE'|'ARRIVED'|'COMPLETED'|'FAILED'|'SKIPPED'|'CANCELLED'
 *
 * `InvitationNotice`: Whether we tell a rider about your invitation. It never tells whether the phone or email has a Waysdrop account.
 *
 * - `EMAIL`: we are emailing them
 * - `NO_EMAIL`: no email this time, for example when they had one today. Do: tell them yourself
 * - `PHONE_ONLY`: we do not text phone numbers. Do: tell them yourself
 *
 * @phpstan-type InvitationNotice 'EMAIL'|'NO_EMAIL'|'PHONE_ONLY'
 *
 * `RiderStatus`: Where a rider is with your company.
 *
 * - `PENDING`: invited, not answered. Next: `ACTIVE`, `DECLINED` or `EXPIRED`. Do: ask them to open the app
 * - `ACTIVE`: on your team; can get jobs. Next: `DETACHED`
 * - `DECLINED`: said no. Final. Do: invite again if you agree with them
 * - `EXPIRED`: 7 days passed, or you withdrew it or invited them again. Final. Do: invite again
 * - `DETACHED`: left or was removed. Final
 *
 * @phpstan-type RiderStatus 'PENDING'|'ACTIVE'|'DECLINED'|'EXPIRED'|'DETACHED'
 *
 * `VehicleStatus`: Whether the vehicle can work. You set it.
 *
 * - `AVAILABLE`: can work. The only one that gets jobs
 * - `UNAVAILABLE`: not in use
 * - `IN_REPAIR`: being repaired
 * - `FAULTY`: broken
 *
 * @phpstan-type VehicleStatus 'AVAILABLE'|'UNAVAILABLE'|'IN_REPAIR'|'FAULTY'
 *
 * `VehicleApproval`: Whether Waysdrop allows the vehicle. You can't set it. A vehicle you add is `VERIFIED` at once, and changing it does not alter this.
 *
 * - `VERIFIED`: allowed; it can get jobs
 * - `UNVERIFIED`: Waysdrop staff blocked it. It gets no new jobs until they allow it again. Do: contact support
 *
 * @phpstan-type VehicleApproval 'VERIFIED'|'UNVERIFIED'
 *
 * `JobAction`: A call you can make now.
 *
 * - `ACCEPT`: `acceptJob`
 * - `DECLINE`: `declineJob`
 * - `ASSIGN`: `assignJob`
 *
 * @phpstan-type JobAction 'ACCEPT'|'DECLINE'|'ASSIGN'
 *
 * `StopAction`: A call you can make now for this stop, for the rider who has the job. An empty list means nothing to do here yet, or ever.
 *
 * - `START`: `startStop`
 * - `ARRIVE`: `arriveAtStop`
 * - `GET_PICKUP_CODE`: `getPickupCode`
 * - `COMPLETE`: `completeStop`
 * - `FAIL`: `failStop`
 *
 * @phpstan-type StopAction 'START'|'ARRIVE'|'GET_PICKUP_CODE'|'COMPLETE'|'FAIL'
 *
 * `DeclineReason`: Why your riders decline.
 *
 * - `PRICE_TOO_LOW`: the pay is too low
 * - `TOO_FAR`: the pickup or route is too far
 * - `NOT_AVAILABLE`: not free now
 * - `CANT_CARRY`: the goods do not suit the vehicle
 * - `OTHER`: something else; add a `note`
 *
 * @phpstan-type DeclineReason 'PRICE_TOO_LOW'|'TOO_FAR'|'NOT_AVAILABLE'|'CANT_CARRY'|'OTHER'
 *
 * `StopFailReason`: Why a stop could not be done.
 *
 * - `RECIPIENT_UNREACHABLE`: nobody answers at the stop
 * - `ADDRESS_NOT_FOUND`: the place cannot be found
 * - `RECIPIENT_REFUSED`: they refuse to hand over or take the goods
 * - `ACCESS_DENIED`: the rider cannot get in
 * - `UNSAFE`: the place is not safe
 * - `OTHER`: something else; add a `note`
 *
 * @phpstan-type StopFailReason 'RECIPIENT_UNREACHABLE'|'ADDRESS_NOT_FOUND'|'RECIPIENT_REFUSED'|'ACCESS_DENIED'|'UNSAFE'|'OTHER'
 *
 * `StopFailRefusal`: Why a drop-off cannot be failed yet (`details.refusal`).
 *
 * - `NOT_ARRIVED`: arrive first
 * - `REPORTED_TOO_FAR`: the location you sent is not at the stop
 * - `NO_LIVE_LOCATION`: we have no position of the rider: send the location again
 * - `STALE_LIVE_LOCATION`: our last position is over 2 minutes old: send a new one
 * - `MOCK_LOCATION`: the position is marked as simulated
 * - `LOW_ACCURACY`: the position is not exact enough (over 100 m)
 * - `LIVE_TOO_FAR`: our last position is not at the stop
 * - `WAIT_LONGER`: wait until `details.canFailAt`
 *
 * @phpstan-type StopFailRefusal 'NOT_ARRIVED'|'REPORTED_TOO_FAR'|'NO_LIVE_LOCATION'|'STALE_LIVE_LOCATION'|'MOCK_LOCATION'|'LOW_ACCURACY'|'LIVE_TOO_FAR'|'WAIT_LONGER'
 *
 * `PhotoFallbackReason`: Why nobody could confirm the rider's pickup code.
 *
 * - `NO_PHONE_OR_INTERNET`: the sender has no phone or internet
 * - `LINK_NOT_RECEIVED`: their link did not arrive
 * - `CODE_NOT_ACCEPTED`: the code was refused
 * - `NOBODY_ABLE_TO_CONFIRM`: nobody there may confirm
 * - `OTHER`: something else; `note` is then required
 *
 * @phpstan-type PhotoFallbackReason 'NO_PHONE_OR_INTERNET'|'LINK_NOT_RECEIVED'|'CODE_NOT_ACCEPTED'|'NOBODY_ABLE_TO_CONFIRM'|'OTHER'
 *
 * `RiderIneligibleReason`: Why a rider cannot take the job or vehicle.
 *
 * - `COURIER_BUSY`: has a job already
 * - `PROFILE_NOT_ACTIVE`: their account is not active
 * - `ACCOUNT_NOT_IN_GOOD_STANDING`: they or the company are suspended or not verified
 * - `MATCHING_OFF`: they switched job requests off in the app
 * - `NO_ELIGIBLE_VEHICLE`: no vehicle that is `AVAILABLE`, not blocked, and of a type the job allows
 * - `PAPERS_EXPIRED`: a vehicle paper is past its date
 * - `MISSING_PACKAGE_TYPES`: they do not carry this kind of goods
 * - `PAY_ON_DELIVERY_OFF`: they cannot take pay-on-delivery jobs
 * - `NO_LOCATION`: no position yet: call `sendRiderLocations`
 * - `LOCATION_STALE`: their last position is over 24 hours old
 * - `SENDER_OR_THEIR_ORG`: they are the sender or work for them
 * - `TOO_MANY_UNPAID`: they accepted as many jobs as allowed that the customers have not paid yet
 * - `PERMISSION_OFF`: the owner switched this work off for them in Waysdrop
 * - `OWNS_VEHICLE`: they own a vehicle, so you cannot give them one
 *
 * @phpstan-type RiderIneligibleReason 'COURIER_BUSY'|'PROFILE_NOT_ACTIVE'|'ACCOUNT_NOT_IN_GOOD_STANDING'|'MATCHING_OFF'|'NO_ELIGIBLE_VEHICLE'|'PAPERS_EXPIRED'|'MISSING_PACKAGE_TYPES'|'PAY_ON_DELIVERY_OFF'|'NO_LOCATION'|'LOCATION_STALE'|'SENDER_OR_THEIR_ORG'|'TOO_MANY_UNPAID'|'PERMISSION_OFF'|'OWNS_VEHICLE'
 *
 * `CollectStatus`: Where the payment of a pay-on-delivery drop-off is.
 *
 * - `NOT_OPEN`: the goods are not collected yet
 * - `AWAITING_PAYMENT`: the receiver can pay now
 * - `PAID`: paid. The stop can be completed
 * - `LOCKED`: Waysdrop support is looking at it
 * - `CLOSED`: ended unpaid
 * - `REFUNDED`: paid back
 *
 * @phpstan-type CollectStatus 'NOT_OPEN'|'AWAITING_PAYMENT'|'PAID'|'LOCKED'|'CLOSED'|'REFUNDED'
 *
 * `FieldError`: One bad field.
 *
 * - `field`: Which one, with dots for nesting.
 * - `message`: What is wrong with it.
 *
 * @phpstan-type FieldError array{
 *   field: string,
 *   message: string,
 * }
 *
 * `MoneyWire`: An exact amount. Read it with a decimal or big-integer type, never a float. `150000` in NGN is 1,500.00 naira.
 *
 * - `amountMinor`: Whole minor units (kobo, cents), as a string.
 * - `currency`: ISO 4217 code. It decides how many minor units make one: 100 for NGN and USD, 1 for JPY.
 *
 * @phpstan-type MoneyWire array{
 *   amountMinor: string,
 *   currency: string,
 * }
 *
 * `PageInfo`: Where you are in a list.
 *
 * - `limit`: The page size used.
 * - `nextCursor`: Send it as `cursor` for the next page. Null on the last page.
 *
 * @phpstan-type PageInfo array{
 *   limit: int,
 *   nextCursor: string|null,
 * }
 *
 * `CourierAccount`: The company, this key and the limits.
 *
 * - `company`: Your company.
 * - `company.id`: The company.
 * - `company.name`: Its name on Waysdrop.
 * - `key`: The key you called with. Never the secret itself.
 * - `key.name`: The name the owner gave it.
 * - `key.hint`: Its start and end, to tell keys apart.
 * - `key.mode`: `test`: practice jobs only. `live`: real jobs.
 * - `key.scopes`: What it may do.
 * - `key.expiresAt`: When it stops working. Null: never.
 * - `livemode`: False with a test key, true with a live one.
 * - `liveAccess`: `NOT_REQUESTED`: the owner has not asked for live access, or Waysdrop said no (the courier website shows why, and the owner can ask again). `REQUESTED`: Waysdrop is checking the company. `APPROVED`: the owner can make live keys. There are no other values. A company that is paused, suspended, switched off or closed gets 403 `COMPANY_NOT_ACTIVE` on every call, this one included, with test and live keys. An approved company that is no longer verified gets the same 403 with a live key, while a test key still answers `APPROVED`.
 * - `limits`: The limits in force now. See "Limits" at the top.
 * - `limits.requestsPerMinute`: Calls with this key.
 * - `limits.companyRequestsPerMinute`: Calls with all keys of the company in this mode.
 * - `limits.positionsPerMinute`: Riders' positions, all keys together.
 * - `limits.locationsPerCall`: Riders in one `sendRiderLocations` call.
 * - `limits.riderInvitesPerDay`: Invitations.
 * - `limits.newVehiclesPerDay`: Vehicles added.
 * - `limits.jobDetailReadsPerDay`: `getJob` answers with customer details.
 * - `limits.practiceJobsPerDay`: Practice jobs. Test keys only.
 *
 * @phpstan-type CourierAccount array{
 *   company: array{
 *     id: string,
 *     name: string,
 *   },
 *   key: array{
 *     name: string,
 *     hint: string,
 *     mode: 'test'|'live'|string,
 *     scopes: list<CourierScope|string>,
 *     expiresAt: string|null,
 *   },
 *   livemode: bool,
 *   liveAccess: 'NOT_REQUESTED'|'REQUESTED'|'APPROVED'|string,
 *   limits: array{
 *     requestsPerMinute: int,
 *     companyRequestsPerMinute: int,
 *     positionsPerMinute: int,
 *     locationsPerCall: int,
 *     riderInvitesPerDay: int,
 *     newVehiclesPerDay: int,
 *     jobDetailReadsPerDay: int,
 *     practiceJobsPerDay: int,
 *   },
 * }
 *
 * `Area`: Roughly where a stop is.
 *
 * - `city`: City or local area. Null when unknown.
 * - `state`: State or region. Null when unknown.
 * - `countryCode`: ISO 3166 two letters.
 *
 * @phpstan-type Area array{
 *   city: string|null,
 *   state: string|null,
 *   countryCode: string,
 * }
 *
 * `StopCustomer`: The exact place and who to ask for. Personal data: show it to the rider and delete it when the job is over.
 *
 * - `addressLine1`: Street address.
 * - `floor`: Floor or unit. Null when not given.
 * - `landmark`: Something near it. Null when not given.
 * - `lat`: Latitude of the pin. Null when there is no good pin: use the address.
 * - `lon`: Longitude of the pin. Null together with `lat`.
 * - `contactName`: Who to ask for. Null when not given.
 * - `contactPhone`: Their phone, with country code. Null when not given.
 * - `instructions`: Their note for the rider. Null when not given.
 *
 * @phpstan-type StopCustomer array{
 *   addressLine1: string,
 *   floor: string|null,
 *   landmark: string|null,
 *   lat: float|null,
 *   lon: float|null,
 *   contactName: string|null,
 *   contactPhone: string|null,
 *   instructions: string|null,
 * }
 *
 * `TotalWeight`: All packages together.
 *
 * - `kg`: Kilograms, as a decimal string.
 * - `quantity`: How many pieces.
 *
 * @phpstan-type TotalWeight array{
 *   kg: string,
 *   quantity: int,
 * }
 *
 * `Goods`: What is carried, without anything the sender typed.
 *
 * - `totalWeight`: Null when unknown.
 * - `packageTypes`: Names of the package types.
 * - `handling`: How to handle them. Empty: nothing special.
 * - `deliverWithinMinutes`: For goods that spoil: deliver within this time after pickup. Null: no limit.
 * - `highValue`: Worth a lot. The value itself is never shown.
 * - `checkRecipientId`: The rider must check the receiver's ID.
 *
 * @phpstan-type Goods array{
 *   totalWeight: TotalWeight|null,
 *   packageTypes: list<string>,
 *   handling: list<'FRAGILE'|'KEEP_UPRIGHT'|'NO_STACKING'|'KEEP_DRY'|'KEEP_FLAT'|'PERISHABLE'|'TEMPERATURE_CONTROLLED'|'LIQUID'|string>,
 *   deliverWithinMinutes: int|null,
 *   highValue: bool,
 *   checkRecipientId: bool,
 * }
 *
 * `PickupTiming`: When to collect.
 *
 * - `urgency`: `PRIORITY`: as fast as possible. `STANDARD`: now. `SCHEDULED`: in the window below.
 * - `from`: Start of the window. Null unless `SCHEDULED`.
 * - `to`: End of the window. Null unless `SCHEDULED`.
 * - `timeZone`: Time zone of the pickup, for showing the window. Null unless `SCHEDULED`.
 *
 * @phpstan-type PickupTiming array{
 *   urgency: 'PRIORITY'|'STANDARD'|'SCHEDULED'|string,
 *   from: string|null,
 *   to: string|null,
 *   timeZone: string|null,
 * }
 *
 * `JobOffer`: One of your riders who can take this request.
 *
 * - `riderId`: Send it to `acceptJob` or `declineJob`.
 * - `riderName`: Their name, so your dispatcher can choose. Null when unknown.
 * - `expiresAt`: Answer before this. It can move later; the offer ends sooner only if the job is taken or cancelled.
 * - `distanceToPickupKm`: About how far the rider is from the pickup, in a straight line, in whole kilometres. Null when unknown.
 * - `nextJob`: True: they are on a job now, and this one would follow it.
 *
 * @phpstan-type JobOffer array{
 *   riderId: string,
 *   riderName: string|null,
 *   expiresAt: string,
 *   distanceToPickupKm: int|null,
 *   nextJob: bool,
 * }
 *
 * `JobRequestStop`: One stop of a request. Area only.
 *
 * - `id`: The stop. It keeps this id after you accept.
 * - `kind`: What happens there.
 * - `position`: Its place in the route, from 1.
 * - `area`: Roughly where.
 * - `windowStart`: Do not come before this. Null: any time.
 * - `windowEnd`: Do not come after this. Null: any time.
 *
 * @phpstan-type JobRequestStop array{
 *   id: string,
 *   kind: StopKind|string,
 *   position: int|null,
 *   area: Area,
 *   windowStart: string|null,
 *   windowEnd: string|null,
 * }
 *
 * `WaitingForPayment`: An accepted request that the customer still has to pay.
 *
 * - `riderId`: Your rider who accepted.
 * - `payBy`: The customer has until then. It can move a little later.
 *
 * @phpstan-type WaitingForPayment array{
 *   riderId: string,
 *   payBy: string,
 * }
 *
 * `JobRequest`: A job your riders can take. Nothing about the customer is in it: accept first.
 *
 * - `object`: Always `job_request`.
 * - `id`: The job. It keeps this id after you accept.
 * - `livemode`: True: a real job. False: a practice job.
 * - `status`: Always `ASSIGNING`.
 * - `actions`: What you can do now.
 * - `offers`: Your riders who can take it, first deadline first. At least one.
 * - `pay`: What your company gets, after Waysdrop's commission.
 * - `customerPaysAfterAccept`: True: accepting agrees the price, and the job is yours only once the customer has paid.
 * - `waitingForPayment`: A rider of yours accepted and the customer has not paid yet. Null: nobody of yours is waiting.
 * - `payOnDelivery`: True: a receiver pays for the goods on their own phone before you hand them over.
 * - `isReturn`: True: a buyer sends an order back to a store.
 * - `timing`: When to collect.
 * - `vehicleType`: The vehicle the customer asked for. Null: any.
 * - `goods`: What is carried.
 * - `stops`: The route, in visiting order.
 * - `distanceKm`: Length of the whole route, in whole kilometres. Null when unknown.
 * - `createdAt`: When it was booked.
 * - `practice`: Only on practice jobs. Live jobs do not have this field.
 *
 * @phpstan-type JobRequest array{
 *   object: 'job_request',
 *   id: string,
 *   livemode: bool,
 *   status: JobStatus|string,
 *   actions: list<JobAction|string>,
 *   offers: list<JobOffer>,
 *   pay: MoneyWire,
 *   customerPaysAfterAccept: bool,
 *   waitingForPayment: WaitingForPayment|null,
 *   payOnDelivery: bool,
 *   isReturn: bool,
 *   timing: PickupTiming,
 *   vehicleType: string|null,
 *   goods: Goods,
 *   stops: list<JobRequestStop>,
 *   distanceKm: int|null,
 *   createdAt: string,
 *   practice?: PracticeHelp,
 * }
 *
 * `Collect`: Pay on delivery at this drop-off. The receiver pays Waysdrop on their own phone. The rider never takes money.
 *
 * - `amount`: What the receiver pays.
 * - `status`: Complete the stop only when `PAID`.
 *
 * @phpstan-type Collect array{
 *   amount: MoneyWire,
 *   status: CollectStatus|string,
 * }
 *
 * `StopPackage`: A package at a stop.
 *
 * - `id`: The package. The same id at its pickup and its drop-off.
 * - `name`: What the sender called it. Null unless `customerDetails` is `VISIBLE`.
 * - `description`: More about it. Null when not given, or unless `customerDetails` is `VISIBLE`.
 * - `quantity`: How many pieces.
 * - `packageType`: Its type.
 *
 * @phpstan-type StopPackage array{
 *   id: string,
 *   name: string|null,
 *   description: string|null,
 *   quantity: int,
 *   packageType: string,
 * }
 *
 * `TripPayReviewStatus`: Where the check of the trip pay is.
 *
 * - `UNDER_REVIEW`: staff are checking it; nothing is paid yet. Next: `APPROVED` or `REJECTED`. Do: nothing, wait for `job.changed`
 * - `APPROVED`: final. It is paid to your company: at once, or, for a drop-off approved while the job still runs, with the job's `pay`
 * - `REJECTED`: final. It is not paid. Contact support if you have a question
 *
 * @phpstan-type TripPayReviewStatus 'UNDER_REVIEW'|'APPROVED'|'REJECTED'
 *
 * `TripPayReview`: The check of the pay for a failed pickup or drop-off.
 *
 * - `status`: Where the check is.
 * - `amount`: What your company gets if it is approved, after commission.
 *
 * @phpstan-type TripPayReview array{
 *   status: TripPayReviewStatus|string,
 *   amount: MoneyWire,
 * }
 *
 * `JobStop`: One stop of a job.
 *
 * - `id`: The stop. Use it in the stop calls.
 * - `kind`: What happens there.
 * - `status`: Where it is now.
 * - `position`: Its place in the route, from 1. Null when it is skipped or cancelled.
 * - `actions`: What you can do now. Empty: nothing.
 * - `codeRequired`: True: a code finishes this stop. At a `PICKUP` the rider shows it (`getPickupCode`). At a `DROPOFF` or `RETURN` the receiver reads theirs out and you send it (`completeStop`).
 * - `area`: Roughly where.
 * - `customer`: The exact place and contact. Null unless `customerDetails` is `VISIBLE`.
 * - `packages`: What to collect or hand over here.
 * - `collect`: Pay on delivery here. Null: nothing to collect.
 * - `windowStart`: Do not come before this. Null: any time.
 * - `windowEnd`: Do not come after this. Null: any time.
 * - `arrivedAt`: When the rider arrived. Null until then.
 * - `completedAt`: When it was finished. Null until then.
 * - `failedReason`: Why it failed. Null unless it failed, or while `graceEndsAt` runs.
 * - `tripPay`: What the trip to this failed stop earns, after commission. For a drop-off it is the way there and the way back, and it is set only if staff checked it: else that pay is just part of the job's `pay`. Null when it earns nothing, while staff check it, and when they reject it.
 * - `tripPayReview`: Set when Waysdrop staff check that pay first. It stays here after the job is over. Until they approve, the job's `pay` leaves it out. Null: no check.
 * - `graceEndsAt`: A failure was reported, and counts from this time. Until then the stop can still be completed. Null: none reported.
 *
 * @phpstan-type JobStop array{
 *   id: string,
 *   kind: StopKind|string,
 *   status: StopStatus|string,
 *   position: int|null,
 *   actions: list<StopAction|string>,
 *   codeRequired: bool,
 *   area: Area,
 *   customer: StopCustomer|null,
 *   packages: list<StopPackage>,
 *   collect: Collect|null,
 *   windowStart: string|null,
 *   windowEnd: string|null,
 *   arrivedAt: string|null,
 *   completedAt: string|null,
 *   failedReason: StopFailReason|string|null,
 *   tripPay: MoneyWire|null,
 *   tripPayReview: TripPayReview|null,
 *   graceEndsAt: string|null,
 * }
 *
 * `Job`: A job of your company. The same shape in the list and in `getJob`; only `getJob` fills in the customer's details.
 *
 * - `object`: Always `job`.
 * - `id`: The job.
 * - `livemode`: True: a real job. False: a practice job.
 * - `status`: Where it is now.
 * - `riderId`: The rider who has it. Send this id in every stop call. Null while the job rests at a sorting centre, between two riders.
 * - `actions`: What you can do with the job now. `ASSIGN` only before collection.
 * - `nextStopId`: The stop to work on now. Null when the job is over.
 * - `appOnly`: Null: run it here or in the app. `SORTING_ROUTE`: it goes through a sorting centre, so run it in the app; stop calls answer 409 `ON_SORTING_ROUTE`.
 * - `customerDetails`: `VISIBLE`: `customer` and package names are filled in. `NOT_INCLUDED`: this is a list; call `getJob` for them. `HIDDEN`: the job is over, so nobody gets them any more.
 * - `pay`: What your company gets, after Waysdrop's commission. It can change when stops change. On a `CANCELLED` job it is the pay that was agreed, not money you got: the stop's `tripPay` says what a trip to a failed stop earned.
 * - `isReturn`: True: a buyer sends an order back to a store.
 * - `timing`: When to collect.
 * - `goods`: What is carried. Null when the job is over.
 * - `stops`: The route, in visiting order. Stops that are skipped or cancelled come last.
 * - `createdAt`: When it was booked.
 * - `updatedAt`: The last change to the job or a stop.
 * - `practice`: Only on practice jobs. Live jobs do not have this field.
 *
 * @phpstan-type Job array{
 *   object: 'job',
 *   id: string,
 *   livemode: bool,
 *   status: JobStatus|string,
 *   riderId: string|null,
 *   actions: list<JobAction|string>,
 *   nextStopId: string|null,
 *   appOnly: 'SORTING_ROUTE'|string|null,
 *   customerDetails: 'VISIBLE'|'NOT_INCLUDED'|'HIDDEN'|string,
 *   pay: MoneyWire,
 *   isReturn: bool,
 *   timing: PickupTiming,
 *   goods: Goods|null,
 *   stops: list<JobStop>,
 *   createdAt: string,
 *   updatedAt: string,
 *   practice?: PracticeHelp,
 * }
 *
 * `JobOrRequest`: Look at `object`: `job_request` or `job`.
 *
 * @phpstan-type JobOrRequest JobRequest|Job
 *
 * `StopProgress`: Where a stop is.
 *
 * - `id`: The stop.
 * - `kind`: What happens there.
 * - `status`: Where it is now.
 * - `actions`: What you can do now. Empty: nothing.
 *
 * @phpstan-type StopProgress array{
 *   id: string,
 *   kind: StopKind|string,
 *   status: StopStatus|string,
 *   actions: list<StopAction|string>,
 * }
 *
 * `JobProgress`: The answer of every write on a job: ids, states and what you can do next. Never customer details; call `getJob` for those.
 *
 * - `jobId`: The job.
 * - `status`: Where the job is now.
 * - `riderId`: The rider who has it. Null while it is a request, or while the job rests at a sorting centre, between two riders.
 * - `actions`: What you can do with the job now.
 * - `nextStopId`: The stop to work on now. Null when the job is over, or not yours yet.
 * - `stops`: The route, in visiting order.
 *
 * @phpstan-type JobProgress array{
 *   jobId: string,
 *   status: JobStatus|string,
 *   riderId: string|null,
 *   actions: list<JobAction|string>,
 *   nextStopId: string|null,
 *   stops: list<StopProgress>,
 * }
 *
 * `PracticeHelp`: What a real person would know. Only on practice jobs.
 *
 * - `dropoffCode`: The receiver's code: send it to `completeStop`.
 * - `wrongCode`: Send this one to see `CODE_INVALID`, and five times to see `CODE_LOCKED`.
 * - `standHere`: Send this as `location` to be at the stop in `nextStopId`.
 * - `standHere.lat`: Latitude.
 * - `standHere.lon`: Longitude.
 * - `standTooFar`: Send this one to see `TOO_FAR_FROM_STOP`.
 * - `standTooFar.lat`: Latitude.
 * - `standTooFar.lon`: Longitude.
 *
 * @phpstan-type PracticeHelp array{
 *   dropoffCode: string,
 *   wrongCode: string,
 *   standHere: array{
 *     lat: float,
 *     lon: float,
 *   },
 *   standTooFar: array{
 *     lat: float,
 *     lon: float,
 *   },
 * }
 *
 * `CreatePracticeJobRequest`: Which kind.
 *
 * - `scenario` (required): What happens in it.
 *
 * @phpstan-type CreatePracticeJobRequest array{
 *   scenario: PracticeScenario,
 * }
 *
 * `PracticeScenario`: A kind of practice job.
 *
 * - `simple`: one pickup, one drop-off
 * - `three_drops`: one pickup, three drop-offs
 * - `pay_on_delivery`: the receiver pays before you hand over
 * - `price_offer`: the customer pays only after you accept, so `acceptJob` answers `PENDING_PAYMENT`
 * - `return`: nobody can take the drop-off. Arrive and call `failStop`, then take the goods back
 *
 * @phpstan-type PracticeScenario 'simple'|'three_drops'|'pay_on_delivery'|'price_offer'|'return'
 *
 * `PracticeEvent`: What the other side does.
 *
 * - `sender_confirms_pickup`: the sender confirms the rider's code, once the rider has arrived
 * - `receiver_pays`: the receiver pays, in a `pay_on_delivery` job, once the goods are collected. No webhook: `collect.status` on the job turns `PAID`
 * - `customer_pays`: the customer pays, in a `price_offer` job you accepted. The job is then yours, unless that rider has another running job by now
 * - `customer_misses_payment`: the customer does not pay in time. The request opens again (`job.changed` with `PAYMENT_MISSED`), but the rider who accepted can't accept it again, as in a real job. The second time the job is cancelled (`job.request_closed`). When none of your other riders can take it, `job.request_closed` comes when the request ends: wait, or play `request_expires` or `another_courier_accepts`
 * - `customer_changes_address`: a drop-off the rider has not arrived at yet moves, on a job you have
 * - `customer_cancels`: the customer cancels. On a request you get `job.request_closed`; on your job `job.cancelled`, and only until the goods are collected
 * - `another_courier_accepts`: someone else takes the request. Not while the customer is paying
 * - `request_expires`: nobody answered in time. Not while the customer is paying
 *
 * @phpstan-type PracticeEvent 'sender_confirms_pickup'|'receiver_pays'|'customer_pays'|'customer_misses_payment'|'customer_changes_address'|'customer_cancels'|'another_courier_accepts'|'request_expires'
 *
 * `PlayPracticeEventRequest`: What should happen.
 *
 * - `event` (required): Who does what.
 *
 * @phpstan-type PlayPracticeEventRequest array{
 *   event: PracticeEvent,
 * }
 *
 * `PracticeEventList`: What your webhook address would have got.
 *
 * - `items`: The last 100 practice events, newest first. No pages.
 *
 * @phpstan-type PracticeEventList array{
 *   items: list<CourierEvent>,
 * }
 *
 * `JobRequestPage`: A page of requests.
 *
 * - `items`: Newest first. Empty: none now.
 * - `page`: For the next page.
 *
 * @phpstan-type JobRequestPage array{
 *   items: list<JobRequest>,
 *   page: PageInfo,
 * }
 *
 * `JobPage`: A page of jobs.
 *
 * - `items`: Newest first, without the customers' details.
 * - `page`: For the next page.
 *
 * @phpstan-type JobPage array{
 *   items: list<Job>,
 *   page: PageInfo,
 * }
 *
 * `AcceptJobRequest`: Who takes it.
 *
 * - `riderId` (required): A rider from the request's `offers`.
 *
 * @phpstan-type AcceptJobRequest array{
 *   riderId: string,
 * }
 *
 * `AcceptJobResult`: What accepting did.
 *
 * - `status`: `ASSIGNED`: the job is yours. `PENDING_PAYMENT`: the price is agreed and the customer pays now. Wait for `job.assigned` (paid, it is yours). If they miss `payBy`, you get `job.changed` with `PAYMENT_MISSED` and the request opens again. The rider who accepted can't accept this job again, not even at a higher price. Another rider of yours can, while `getJob` lists them in `offers`. If it answers `JOB_NOT_FOUND`, none of your riders can. `job.request_closed` means it is gone.
 * - `payBy`: With `PENDING_PAYMENT`: the customer has until then. Else null.
 * - `job`: The job. Null with `PENDING_PAYMENT`. Call `getJob` for the address and contacts.
 *
 * @phpstan-type AcceptJobResult array{
 *   status: 'ASSIGNED'|'PENDING_PAYMENT'|string,
 *   payBy: string|null,
 *   job: JobProgress|null,
 * }
 *
 * `DeclineJobRequest`: Who declines, and why.
 *
 * - `riderIds` (required): Riders from the request's `offers`. Name all of them to refuse for the company.
 * - `reason` (optional): Why. Optional.
 * - `note` (optional): More about it, for Waysdrop staff. Optional.
 *
 * @phpstan-type DeclineJobRequest array{
 *   riderIds: list<string>,
 *   reason?: DeclineReason,
 *   note?: string,
 * }
 *
 * `DeclineJobResult`: What declining did.
 *
 * - `declinedRiderIds`: Riders whose offer has ended.
 * - `remainingRiderIds`: Your riders who can still take it. Empty: the request is closed for you.
 *
 * @phpstan-type DeclineJobResult array{
 *   declinedRiderIds: list<string>,
 *   remainingRiderIds: list<string>,
 * }
 *
 * `AssignJobRequest`: From whom to whom.
 *
 * - `riderId` (required): The rider who gets the job.
 * - `expectedRiderId` (required): The rider who has it now (the job's `riderId`). If that changed, nothing moves and you get 409 `JOB_RIDER_CHANGED`.
 *
 * @phpstan-type AssignJobRequest array{
 *   riderId: string,
 *   expectedRiderId: string,
 * }
 *
 * `RiderLocation`: Where the rider is, as their phone measured it.
 *
 * - `lat` (required): Latitude.
 * - `lon` (required): Longitude.
 * - `accuracyM` (optional): How exact it is, in metres, as the phone says. Left out: unknown, and no accuracy is counted in your favour.
 * - `capturedAt` (optional): When the phone measured it. At most 2 minutes ago in a stop call, 60 seconds in `sendRiderLocations`, and never in the future. Left out: now.
 * - `mocked` (optional): True when the phone says the position is simulated. Always pass it on when you know it. Left out: false.
 *
 * @phpstan-type RiderLocation array{
 *   lat: float,
 *   lon: float,
 *   accuracyM?: float,
 *   capturedAt?: string,
 *   mocked?: bool,
 * }
 *
 * `StartStopRequest`: Who is on the way.
 *
 * - `riderId` (required): The rider this is about. Required: we never guess it from the key.
 *
 * @phpstan-type StartStopRequest array{
 *   riderId: string,
 * }
 *
 * `ArriveAtStopRequest`: Who arrived, and where they are.
 *
 * - `riderId` (required): The rider this is about. Required: we never guess it from the key.
 * - `location` (required): Where they are now.
 *
 * @phpstan-type ArriveAtStopRequest array{
 *   riderId: string,
 *   location: RiderLocation,
 * }
 *
 * `PhotoFallback`: Only for a pickup nobody can confirm.
 *
 * - `reason` (required): Why.
 * - `note` (optional): More about it. Required with `OTHER`.
 *
 * @phpstan-type PhotoFallback array{
 *   reason: PhotoFallbackReason,
 *   note?: string,
 * }
 *
 * `CompleteStopRequest`: How the stop was finished.
 *
 * - `riderId` (required): The rider this is about. Required: we never guess it from the key.
 * - `location` (required): Where the rider is now.
 * - `code` (optional): The receiver's 4 digits. Required at a drop-off or return with `codeRequired: true`. Do not send it at a pickup. Keep it as text: `0482` is a real code.
 * - `proofIds` (optional): Up to one photo and one signature from `uploadProof`. Optional, except with `photoFallback` (one photo).
 * - `receiverName` (optional): Who took it. Optional. Drop-offs and returns only.
 * - `photoFallback` (optional): Only at a pickup, when nobody can confirm the code.
 *
 * @phpstan-type CompleteStopRequest array{
 *   riderId: string,
 *   location: RiderLocation,
 *   code?: string,
 *   proofIds?: list<string>,
 *   receiverName?: string,
 *   photoFallback?: PhotoFallback,
 * }
 *
 * `FailStopRequest`: Why the stop could not be done.
 *
 * - `riderId` (required): The rider this is about. Required: we never guess it from the key.
 * - `location` (required): Where the rider is now.
 * - `reason` (required): What happened.
 * - `note` (optional): More about it. Optional.
 *
 * @phpstan-type FailStopRequest array{
 *   riderId: string,
 *   location: RiderLocation,
 *   reason: StopFailReason,
 *   note?: string,
 * }
 *
 * `StopActionResult`: What the action did.
 *
 * - `stopId`: The stop you acted on.
 * - `job`: The job as it is now. Go on with `nextStopId`.
 * - `returnStopIds`: Returns to the sender that a failed drop-off added. Else empty.
 * - `skippedStopIds`: Drop-offs a failed pickup made pointless. Else empty.
 * - `tripPay`: What the trip to a failed stop earns, after commission. For a drop-off, set only if staff checked it. Null when it earns nothing, while staff check it, and when they reject it.
 * - `tripPayReview`: Set when Waysdrop staff check the trip pay of a failed pickup or drop-off before paying it. A drop-off is checked when only your server said the rider was there. Null: no check.
 *
 * @phpstan-type StopActionResult array{
 *   stopId: string,
 *   job: JobProgress,
 *   returnStopIds: list<string>,
 *   skippedStopIds: list<string>,
 *   tripPay: MoneyWire|null,
 *   tripPayReview: TripPayReview|null,
 * }
 *
 * `PickupCode`: What the rider shows at a pickup. Secret.
 *
 * - `stopId`: The pickup.
 * - `riderId`: Only this rider may show it.
 * - `code`: 4 digits. Keep it as text.
 * - `qrText`: Draw exactly this text as a QR code, unchanged: the same one the Waysdrop app shows. Works once. About 230 characters, so use the low error correction level (L), dark on a white background, and no logo.
 * - `expiresAt`: The QR stops working then, about 45 seconds after you asked. Ask again for a new one, about every 30 seconds while it is on screen. The digits stay the same.
 * - `confirmBy`: Who confirms: the `STORE`, the `SENDER` in their app, or the `CONTACT` at the pickup, through a link we send them.
 * - `linkSent`: True: the contact has their link.
 *
 * @phpstan-type PickupCode array{
 *   stopId: string,
 *   riderId: string,
 *   code: string,
 *   qrText: string,
 *   expiresAt: string,
 *   confirmBy: 'STORE'|'SENDER'|'CONTACT'|string,
 *   linkSent: bool,
 * }
 *
 * `UploadProofRequest`: One image for one stop.
 *
 * - `riderId` (required): The rider this is about. Required: we never guess it from the key.
 * - `stopId` (required): The stop it proves.
 * - `kind` (required): What the image is.
 * - `file` (required): The image: JPG, PNG, WebP or AVIF, up to 9 MB.
 *
 * @phpstan-type UploadProofRequest array{
 *   riderId: string,
 *   stopId: string,
 *   kind: 'PHOTO'|'SIGNATURE',
 *   file: CourierFile,
 * }
 *
 * `Proof`: A stored image, not used yet.
 *
 * - `id`: Send it in `proofIds`.
 * - `kind`: What it is.
 * - `stopId`: The only stop it works for.
 * - `riderId`: The only rider it works for.
 * - `expiresAt`: It is deleted then if you have not used it.
 *
 * @phpstan-type Proof array{
 *   id: string,
 *   kind: 'PHOTO'|'SIGNATURE'|string,
 *   stopId: string,
 *   riderId: string,
 *   expiresAt: string,
 * }
 *
 * `Rider`: A rider, or an invitation nobody accepted yet.
 *
 * - `id`: The rider. This is the `riderId` in every other call. Null until they accept the invitation.
 * - `invitationId`: The invitation. It stays after they accept, so you can match the two. Null for the owner.
 * - `status`: Where they are with your company.
 * - `role`: `OWNER`: the company owner, who can ride too. `MEMBER`: everyone else.
 * - `name`: Their name on Waysdrop, or the one you invited. Null when you gave none.
 * - `title`: Job title in your company. Null for the owner.
 * - `vehicleId`: The vehicle they ride. Null: none, so they get no jobs.
 * - `activeJobIds`: Jobs they have now.
 * - `lastSeenAt`: When we last got a position. Null: not in the last 24 hours, so they get no requests.
 * - `inviteExpiresAt`: When the invitation ends. Null unless `PENDING`.
 * - `createdAt`: When they were invited or joined.
 *
 * @phpstan-type Rider array{
 *   id: string|null,
 *   invitationId: string|null,
 *   status: RiderStatus|string,
 *   role: 'OWNER'|'MEMBER'|string,
 *   name: string|null,
 *   title: string|null,
 *   vehicleId: string|null,
 *   activeJobIds: list<string>,
 *   lastSeenAt: string|null,
 *   inviteExpiresAt: string|null,
 *   createdAt: string,
 * }
 *
 * `InvitedRider`: The invitation you sent, and whether we tell them about it.
 *
 * - `id`: The rider. This is the `riderId` in every other call. Null until they accept the invitation.
 * - `invitationId`: The invitation. It stays after they accept, so you can match the two. Null for the owner.
 * - `status`: Where they are with your company.
 * - `role`: `OWNER`: the company owner, who can ride too. `MEMBER`: everyone else.
 * - `name`: Their name on Waysdrop, or the one you invited. Null when you gave none.
 * - `title`: Job title in your company. Null for the owner.
 * - `vehicleId`: The vehicle they ride. Null: none, so they get no jobs.
 * - `activeJobIds`: Jobs they have now.
 * - `lastSeenAt`: When we last got a position. Null: not in the last 24 hours, so they get no requests.
 * - `inviteExpiresAt`: When the invitation ends. Null unless `PENDING`.
 * - `createdAt`: When they were invited or joined.
 * - `notice`: Whether we tell them. It never tells whether the phone or email has a Waysdrop account.
 *
 * @phpstan-type InvitedRider array{
 *   id: string|null,
 *   invitationId: string|null,
 *   status: RiderStatus|string,
 *   role: 'OWNER'|'MEMBER'|string,
 *   name: string|null,
 *   title: string|null,
 *   vehicleId: string|null,
 *   activeJobIds: list<string>,
 *   lastSeenAt: string|null,
 *   inviteExpiresAt: string|null,
 *   createdAt: string,
 *   notice: InvitationNotice|string,
 * }
 *
 * `RiderPage`: A page of riders.
 *
 * - `items`: Newest first.
 * - `page`: For the next page.
 *
 * @phpstan-type RiderPage array{
 *   items: list<Rider>,
 *   page: PageInfo,
 * }
 *
 * `InviteRiderRequest`: Who to invite. At least a phone or an email.
 *
 * - `name` (required): Their name, for your list.
 * - `phone` (optional): With country code. They must have verified this number on Waysdrop.
 * - `email` (optional): They must have verified this address on Waysdrop.
 * - `title` (optional): Job title. Left out: `Employee`.
 *
 * @phpstan-type InviteRiderRequest array{
 *   name: string,
 *   phone?: string,
 *   email?: string,
 *   title?: string,
 * }
 *
 * `UpdateRiderRequest`: What changes.
 *
 * - `title` (required): New job title.
 *
 * @phpstan-type UpdateRiderRequest array{
 *   title: string,
 * }
 *
 * `RemovedRider`: Done.
 *
 * - `id`: The rider. Null for a withdrawn invitation.
 * - `invitationId`: The invitation, when there was one.
 * - `status`: `DETACHED`, or `EXPIRED` for a withdrawn invitation.
 *
 * @phpstan-type RemovedRider array{
 *   id: string|null,
 *   invitationId: string|null,
 *   status: RiderStatus|string,
 * }
 *
 * `RiderLocationEntry`: One rider.
 *
 * - `riderId` (required): The rider this is about. Required: we never guess it from the key.
 * - `lat` (required): Latitude.
 * - `lon` (required): Longitude.
 * - `accuracyM` (optional): How exact it is, in metres, as the phone says. Left out: unknown, and no accuracy is counted in your favour.
 * - `capturedAt` (optional): When the phone measured it. At most 2 minutes ago in a stop call, 60 seconds in `sendRiderLocations`, and never in the future. Left out: now.
 * - `mocked` (optional): True when the phone says the position is simulated. Always pass it on when you know it. Left out: false.
 *
 * @phpstan-type RiderLocationEntry array{
 *   riderId: string,
 *   lat: float,
 *   lon: float,
 *   accuracyM?: float,
 *   capturedAt?: string,
 *   mocked?: bool,
 * }
 *
 * `RiderLocationsRequest`: Many riders in one call.
 *
 * - `locations` (required): 1 to 100 entries, each rider once.
 *
 * @phpstan-type RiderLocationsRequest array{
 *   locations: list<RiderLocationEntry>,
 * }
 *
 * `RiderLocationsResult`: One result per entry, in your order.
 *
 * - `results`: The results.
 * - `results[].riderId`: The rider.
 * - `results[].saved`: True: this is their position now.
 * - `results[].reason`: Why it was not saved. `RIDER_NOT_FOUND`: not a rider of yours; stop sending it. `TOO_SOON`: less than half a second after the last one. `TOO_OLD`: `capturedAt` is over 60 seconds old or in the future; check your clock. `PHONE_USED`: the rider's own Waysdrop app sent one in the last 60 seconds, and that counts. `NOT_USED`: we could not trust it. After the last four, send the next one as usual. Null when saved.
 *
 * @phpstan-type RiderLocationsResult array{
 *   results: list<array{
 *     riderId: string,
 *     saved: bool,
 *     reason: 'RIDER_NOT_FOUND'|'TOO_SOON'|'TOO_OLD'|'PHONE_USED'|'NOT_USED'|string|null,
 *   }>,
 * }
 *
 * `VehiclePaper`: One paper of a vehicle. The file is never shown.
 *
 * - `paper`: Which paper.
 * - `onFile`: True: we have it.
 * - `expiresOn`: The date on it. After that date the vehicle can lose jobs that need it. Null when nobody said.
 *
 * @phpstan-type VehiclePaper array{
 *   paper: 'VEHICLE_INSURANCE'|'VEHICLE_LICENSE'|'DRIVER_LICENSE'|'RIDERS_CARD'|'HACKNEY_PERMIT'|'CMR_PAPER'|'NURTW_MEMBERSHIP_CARD'|string,
 *   onFile: bool,
 *   expiresOn: string|null,
 * }
 *
 * `Vehicle`: A vehicle of your company.
 *
 * - `id`: The vehicle.
 * - `type`: What it is.
 * - `type.id`: From `listVehicleTypes`.
 * - `type.name`: Its name.
 * - `riderId`: Who rides it. Null: nobody.
 * - `status`: Whether it can work.
 * - `approval`: `VERIFIED` unless Waysdrop staff blocked it.
 * - `registrationNumber`: Number plate. Null when not given.
 * - `vin`: Chassis number. Null when not given.
 * - `make`: Maker. Null when not given.
 * - `model`: Model. Null when not given.
 * - `year`: Year made. Null when not given.
 * - `colour`: Colour. Null when not given.
 * - `imageUrl`: A photo of it.
 * - `papers`: Its papers. Empty: none known.
 * - `createdAt`: When it was added.
 * - `updatedAt`: The last change.
 *
 * @phpstan-type Vehicle array{
 *   id: string,
 *   type: array{
 *     id: string,
 *     name: string,
 *   },
 *   riderId: string|null,
 *   status: VehicleStatus|string,
 *   approval: VehicleApproval|string,
 *   registrationNumber: string|null,
 *   vin: string|null,
 *   make: string|null,
 *   model: string|null,
 *   year: string|null,
 *   colour: string|null,
 *   imageUrl: string,
 *   papers: list<VehiclePaper>,
 *   createdAt: string,
 *   updatedAt: string,
 * }
 *
 * `VehiclePage`: A page of vehicles.
 *
 * - `items`: Newest first.
 * - `page`: For the next page.
 *
 * @phpstan-type VehiclePage array{
 *   items: list<Vehicle>,
 *   page: PageInfo,
 * }
 *
 * `AddVehicleRequest`: The new vehicle.
 *
 * - `typeId` (required): From `listVehicleTypes`.
 * - `registrationNumber` (optional): Number plate.
 * - `vin` (optional): Chassis number.
 * - `make` (optional): Maker.
 * - `model` (optional): Model.
 * - `year` (required): Year made, 4 digits.
 * - `colour` (optional): Colour.
 * - `imageUrl` (required): A photo: the `imageUrl` from `uploadVehiclePhoto`.
 * - `status` (required): Whether it can work.
 *
 * @phpstan-type AddVehicleRequest array{
 *   typeId: string,
 *   registrationNumber?: string,
 *   vin?: string,
 *   make?: string,
 *   model?: string,
 *   year: string,
 *   colour?: string,
 *   imageUrl: string,
 *   status: VehicleStatus,
 * }
 *
 * `UpdateVehicleRequest`: Only what changes. A field you leave out stays as it is.
 *
 * - `registrationNumber` (optional): Number plate.
 * - `vin` (optional): Chassis number.
 * - `make` (optional): Maker.
 * - `model` (optional): Model.
 * - `year` (optional): Year made, 4 digits.
 * - `colour` (optional): Colour.
 * - `imageUrl` (optional): A photo: the `imageUrl` from `uploadVehiclePhoto`.
 * - `status` (optional): Whether it can work.
 * - `riderId` (optional): Who rides it. Null takes it back from its rider.
 *
 * @phpstan-type UpdateVehicleRequest array{
 *   registrationNumber?: string,
 *   vin?: string,
 *   make?: string,
 *   model?: string,
 *   year?: string,
 *   colour?: string,
 *   imageUrl?: string,
 *   status?: VehicleStatus,
 *   riderId?: string|null,
 * }
 *
 * `RemovedVehicle`: Done.
 *
 * - `id`: The vehicle.
 * - `removed`: Always true.
 *
 * @phpstan-type RemovedVehicle array{
 *   id: string,
 *   removed: true,
 * }
 *
 * `VehicleType`: A kind of vehicle.
 *
 * - `id`: Send it as `typeId`.
 * - `name`: Its name.
 *
 * @phpstan-type VehicleType array{
 *   id: string,
 *   name: string,
 * }
 *
 * `VehicleTypeList`: Every kind.
 *
 * - `items`: All of them, by name. No pages.
 *
 * @phpstan-type VehicleTypeList array{
 *   items: list<VehicleType>,
 * }
 *
 * `UploadVehiclePhotoRequest`: One photo.
 *
 * - `file` (required): The photo: JPG, PNG, WebP or AVIF, up to 9 MB.
 *
 * @phpstan-type UploadVehiclePhotoRequest array{
 *   file: CourierFile,
 * }
 *
 * `VehiclePhoto`: A stored photo.
 *
 * - `imageUrl`: Send it as `imageUrl`. Anyone with this address can see the photo.
 *
 * @phpstan-type VehiclePhoto array{
 *   imageUrl: string,
 * }
 *
 * `JobRequestedEventObject`: `data.object` of a `job.requested` event.
 *
 * - `id`: The job. Read it with GET /api/courier/jobs/{id}.
 * - `offers`: The riders of the company who can take it now. A newer job.requested for the same job replaces this list.
 * - `offers[].riderId`: A rider who can take it.
 * - `offers[].expiresAt`: Answer before this.
 * - `expiresAt`: The last of these deadlines.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type JobRequestedEventObject array{
 *   object: 'job',
 *   id: string,
 *   status: 'ASSIGNING',
 *   offers: list<array{
 *     riderId: string,
 *     expiresAt: string,
 *   }>,
 *   expiresAt: string,
 *   updatedAt: string,
 * }
 *
 * `JobRequestedEvent`: `job.requested`: Your riders can take a job.
 *
 * Sent when: an offer reaches a rider of the company. One event per company and job, not per rider. It is sent again when a new round of offers starts after the request closed: treat the newest one as current.
 *
 * @phpstan-type JobRequestedEvent array{
 *   id: string,
 *   type: 'job.requested',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: JobRequestedEventObject, previous?: array<string, mixed>}
 * }
 *
 * `JobRequestClosedEventObject`: `data.object` of a `job.request_closed` event.
 *
 * - `id`: The job. Read it with GET /api/courier/jobs/{id}.
 * - `closeReason`: TAKEN: another company or rider has it. EXPIRED: nobody answered in time; sent when the next round of offers starts, not at the exact minute. DECLINED: your riders declined. CLOSED: it was cancelled, or changed so that your riders cannot take it.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type JobRequestClosedEventObject array{
 *   object: 'job',
 *   id: string,
 *   closeReason: 'TAKEN'|'EXPIRED'|'DECLINED'|'CLOSED'|string,
 *   updatedAt: string,
 * }
 *
 * `JobRequestClosedEvent`: `job.request_closed`: None of your riders can take the job any more.
 *
 * Sent when: the company's last open offer on the job ends without the job becoming its own. A request that simply ran out is announced when the next round of offers starts, not at the exact minute: go by `expiresAt`.
 *
 * @phpstan-type JobRequestClosedEvent array{
 *   id: string,
 *   type: 'job.request_closed',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: JobRequestClosedEventObject, previous?: array<string, mixed>}
 * }
 *
 * `JobAssignedEventObject`: `data.object` of a `job.assigned` event.
 *
 * - `id`: The job. Read it with GET /api/courier/jobs/{id}.
 * - `status`: Where the job is now.
 * - `riderId`: The rider who has the job.
 * - `previousRiderId`: The rider of yours who had it before. Null: it is new to your company.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type JobAssignedEventObject array{
 *   object: 'job',
 *   id: string,
 *   status: 'PACKAGE_ASSIGNED'|'PACKAGE_COLLECTED'|'IN_TRANSIT'|string,
 *   riderId: string,
 *   previousRiderId: string|null,
 *   updatedAt: string,
 * }
 *
 * `JobAssignedEvent`: `job.assigned`: A rider of yours has the job.
 *
 * Sent when: a rider of the company accepts, or the job moves to another of its riders, through the API or the app.
 *
 * @phpstan-type JobAssignedEvent array{
 *   id: string,
 *   type: 'job.assigned',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: JobAssignedEventObject, previous?: array<string, mixed>}
 * }
 *
 * `JobUnassignedEventObject`: `data.object` of a `job.unassigned` event.
 *
 * - `id`: The job. Read it with GET /api/courier/jobs/{id}.
 * - `previousRiderId`: The rider of yours who had it.
 * - `reason`: HANDED_OVER: given to a rider outside your company. OTHER: reserved, nothing sends it today. Handle it, and any reason you don't know, the same way: the job is no longer yours.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type JobUnassignedEventObject array{
 *   object: 'job',
 *   id: string,
 *   previousRiderId: string,
 *   reason: 'HANDED_OVER'|'OTHER'|string,
 *   updatedAt: string,
 * }
 *
 * `JobUnassignedEvent`: `job.unassigned`: The job left your company.
 *
 * Sent when: a handover in the app gives the job to a rider outside the company. The reason `OTHER` is reserved, nothing sends it today.
 *
 * @phpstan-type JobUnassignedEvent array{
 *   id: string,
 *   type: 'job.unassigned',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: JobUnassignedEventObject, previous?: array<string, mixed>}
 * }
 *
 * `JobChangedEventObject`: `data.object` of a `job.changed` event.
 *
 * - `id`: The job. Read it with GET /api/courier/jobs/{id}.
 * - `status`: Where the job is now. ASSIGNING: still a request. A final state comes here only with TRIP_PAY_REVIEW.
 * - `riderId`: The rider who has the job. Null for a request, or while the job rests at a sorting centre, between two riders.
 * - `changes`: What changed. For PAY, read the job. PAYMENT_MISSED: you accepted, the customer did not pay in time, and the request is open again. The rider who accepted can't accept it again; another rider of yours can, while the job lists them in offers. A collection sends separate STOPS and STATUS events. TRIP_PAY_REVIEW: staff decided about the pay of a failed pickup or drop-off; read the job. This one can come after the job is over.
 * - `expiresAt`: Answer the request before this. Null for a job.
 * - `stops`: Every stop, in visiting order.
 * - `stops[].id`: The stop.
 * - `stops[].kind`: What happens there.
 * - `stops[].position`: Its place in the route. Null when skipped or cancelled.
 * - `stops[].status`: Where it is now.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type JobChangedEventObject array{
 *   object: 'job',
 *   id: string,
 *   status: 'ASSIGNING'|'PACKAGE_ASSIGNED'|'PACKAGE_COLLECTED'|'IN_TRANSIT'|'DELIVERED'|'PARTIALLY_DELIVERED'|'RETURNED'|'CANCELLED'|string,
 *   riderId: string|null,
 *   changes: list<'STATUS'|'STOPS'|'PAY'|'EXPIRES_AT'|'PAYMENT_MISSED'|'TRIP_PAY_REVIEW'|string>,
 *   expiresAt: string|null,
 *   stops: list<array{
 *     id: string,
 *     kind: 'PICKUP'|'DROPOFF'|'RETURN'|'HANDOVER'|string,
 *     position: int|null,
 *     status: 'PENDING'|'EN_ROUTE'|'ARRIVED'|'COMPLETED'|'FAILED'|'SKIPPED'|'CANCELLED'|string,
 *   }>,
 *   updatedAt: string,
 * }
 *
 * `JobChangedEvent`: `job.changed`: The state, stops or pay of your job changed, or a request got more time or opened again.
 *
 * Sent when: the job or one of its stops moves to another state, stops are added or removed, the pay changes, the deadline of a request moves, or an accepted request is not paid in time and opens again, or staff decide about the pay of a failed pickup or drop-off. Not for a change that has its own event (assigned, cancelled, completed). A collection sends several events, first with STOPS and then with STATUS: read the job after each. With PAYMENT_MISSED and expiresAt null, none of your riders can take the job now; job.request_closed follows when the request ends.
 *
 * @phpstan-type JobChangedEvent array{
 *   id: string,
 *   type: 'job.changed',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: JobChangedEventObject, previous?: array<string, mixed>}
 * }
 *
 * `JobCancelledEventObject`: `data.object` of a `job.cancelled` event.
 *
 * - `id`: The job. Read it with GET /api/courier/jobs/{id}.
 * - `riderId`: The rider who had it. Tell them to stop. Null when the job was resting at a sorting centre, between two riders.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type JobCancelledEventObject array{
 *   object: 'job',
 *   id: string,
 *   status: 'CANCELLED',
 *   riderId: string|null,
 *   updatedAt: string,
 * }
 *
 * `JobCancelledEvent`: `job.cancelled`: Your job was cancelled.
 *
 * Sent when: the customer or Waysdrop cancels, or a failed pickup leaves nothing to deliver.
 *
 * @phpstan-type JobCancelledEvent array{
 *   id: string,
 *   type: 'job.cancelled',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: JobCancelledEventObject, previous?: array<string, mixed>}
 * }
 *
 * `JobCompletedEventObject`: `data.object` of a `job.completed` event.
 *
 * - `id`: The job. Read it with GET /api/courier/jobs/{id}.
 * - `status`: DELIVERED: everything. PARTIALLY_DELIVERED: some of it. RETURNED: all went back to the sender.
 * - `riderId`: The rider who did it.
 * - `stops`: Every stop, in visiting order.
 * - `stops[].id`: The stop.
 * - `stops[].kind`: What happens there.
 * - `stops[].position`: Its place in the route. Null when skipped or cancelled.
 * - `stops[].status`: Where it is now.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type JobCompletedEventObject array{
 *   object: 'job',
 *   id: string,
 *   status: 'DELIVERED'|'PARTIALLY_DELIVERED'|'RETURNED'|string,
 *   riderId: string,
 *   stops: list<array{
 *     id: string,
 *     kind: 'PICKUP'|'DROPOFF'|'RETURN'|'HANDOVER'|string,
 *     position: int|null,
 *     status: 'PENDING'|'EN_ROUTE'|'ARRIVED'|'COMPLETED'|'FAILED'|'SKIPPED'|'CANCELLED'|string,
 *   }>,
 *   updatedAt: string,
 * }
 *
 * `JobCompletedEvent`: `job.completed`: Your job is over.
 *
 * Sent when: the last stop ends.
 *
 * @phpstan-type JobCompletedEvent array{
 *   id: string,
 *   type: 'job.completed',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: JobCompletedEventObject, previous?: array<string, mixed>}
 * }
 *
 * `RiderUpdatedEventObject`: `data.object` of a `rider.updated` event.
 *
 * - `id`: The rider's id, or the invitation's while nobody has accepted.
 * - `riderId`: The rider, for every other call. Null until they accept.
 * - `invitationId`: The invitation. Null for the owner.
 * - `status`: Where they are with the company.
 * - `vehicleId`: The vehicle they ride. Null: none.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type RiderUpdatedEventObject array{
 *   object: 'rider',
 *   id: string,
 *   riderId: string|null,
 *   invitationId: string|null,
 *   status: 'PENDING'|'ACTIVE'|'DECLINED'|'EXPIRED'|'DETACHED'|string,
 *   vehicleId: string|null,
 *   updatedAt: string,
 * }
 *
 * `RiderUpdatedEvent`: `rider.updated`: A rider or an invitation changed.
 *
 * Sent when: an invitation is made, answered, withdrawn or runs out; a rider leaves or is removed; or their vehicle changes.
 *
 * @phpstan-type RiderUpdatedEvent array{
 *   id: string,
 *   type: 'rider.updated',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: RiderUpdatedEventObject, previous?: array<string, mixed>}
 * }
 *
 * `VehicleUpdatedEventObject`: `data.object` of a `vehicle.updated` event.
 *
 * - `id`: The vehicle.
 * - `typeId`: What kind it is.
 * - `status`: Whether it can work.
 * - `approval`: VERIFIED unless Waysdrop staff blocked it (UNVERIFIED).
 * - `riderId`: Who rides it. Null: nobody.
 * - `removed`: True: you removed it.
 * - `updatedAt`: When this happened.
 *
 * @phpstan-type VehicleUpdatedEventObject array{
 *   object: 'vehicle',
 *   id: string,
 *   typeId: string,
 *   status: 'AVAILABLE'|'UNAVAILABLE'|'IN_REPAIR'|'FAULTY'|string,
 *   approval: 'VERIFIED'|'UNVERIFIED'|string,
 *   riderId: string|null,
 *   removed: bool,
 *   updatedAt: string,
 * }
 *
 * `VehicleUpdatedEvent`: `vehicle.updated`: A vehicle changed.
 *
 * Sent when: a vehicle is added, changed, given to a rider, taken back or removed, or Waysdrop staff block it or allow it again.
 *
 * @phpstan-type VehicleUpdatedEvent array{
 *   id: string,
 *   type: 'vehicle.updated',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: VehicleUpdatedEventObject, previous?: array<string, mixed>}
 * }
 *
 * `PingEventObject`: `data.object` of a `ping` event.
 *
 * @phpstan-type PingEventObject array{
 *   object: 'ping',
 *   id: string,
 *   message: string,
 * }
 *
 * `PingEvent`: `ping`: A test event.
 *
 * Sent when: the owner sends a test event to an address on the courier website. `livemode` follows the address: true for a live one, false for a test one. No job changed. Answer with any 2xx.
 *
 * @phpstan-type PingEvent array{
 *   id: string,
 *   type: 'ping',
 *   apiVersion: string,
 *   createdAt: string,
 *   livemode: bool,
 *   account: array{id: string},
 *   sequence: int,
 *   data: array{object: PingEventObject, previous?: array<string, mixed>}
 * }
 *
 * `CourierEvent`: An event. Switch on `type`, and `data.object` has that event's fields. New types can appear: do nothing for one you don't know. Do nothing for `ping` (the website's test button) either.
 *
 * Every event has:
 * - `id`: `evt_` and a UUID. The same event can come twice with the same id: skip one you have handled.
 * - `sequence`: goes up for each job, rider or vehicle (`data.object.id`). Skip an event lower than the last one you used. It can jump.
 * - `livemode`: true for a real job, false for a practice job.
 * - `data.previous`: only the changed fields, when known.
 *
 * @phpstan-type CourierEvent JobRequestedEvent|JobRequestClosedEvent|JobAssignedEvent|JobUnassignedEvent|JobChangedEvent|JobCancelledEvent|JobCompletedEvent|RiderUpdatedEvent|VehicleUpdatedEvent|PingEvent
 *
 * `CourierFile`: An image to upload, JPG, PNG, WebP or AVIF, up to 9 MB: its bytes as a string, an open stream (`fopen($path, 'rb')`), a PSR-7 stream, or `new \SplFileInfo($path)` for a file on this computer. A plain string is never read as a path.
 *
 * @phpstan-type CourierFile string|resource|\Psr\Http\Message\StreamInterface|\SplFileInfo
 *
 * `CourierRequestOptions`: Options of one call:
 * - `timeout`: how long one try may take, in seconds. Default: the client's.
 * - `correlationId`: your own id for the call, to find it in your logs and ours. A UUID is best. Left out: Waysdrop makes one.
 * - `shouldStop`: asked before each try, during each wait and while a call is under way; return true to stop, and the call throws `CallStopped`. With your own `http` client a try under way ends by its `timeout`.
 *
 * @phpstan-type CourierRequestOptions array{timeout?: int|float, correlationId?: string, shouldStop?: callable(): bool}
 *
 * `CourierWriteOptions`: Options of one call that changes something: those of `CourierRequestOptions`, and
 * - `idempotencyKey`: for 24 hours, the same key never acts twice. The client makes one for each call and uses it again on its own retries. Pass your own, saved with the action, to repeat the call after your program restarts. 1 to 255 letters, digits, `_`, `.`, `:` or `-`.
 *
 * @phpstan-type CourierWriteOptions array{timeout?: int|float, correlationId?: string, shouldStop?: callable(): bool, idempotencyKey?: string}
 *
 */
final class CourierTypes
{
}
