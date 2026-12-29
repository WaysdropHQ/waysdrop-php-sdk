<?php

declare(strict_types=1);

namespace Waysdrop\Types;

/**
 * Partner API response shapes for static analysis and IDE autocomplete.
 *
 * @phpstan-type DisplayMoney array{usd: float, local?: array{currency: string, amount: float, symbol?: string, isStale?: bool, fromSnapshot?: bool}}
 * @phpstan-type DistanceInfo array{distanceKm: float, etaSeconds: float}
 * @phpstan-type GeoLocation array{
 *   id?: string,
 *   addressLine1?: string,
 *   lgaOrCity?: string,
 *   state?: string,
 *   country?: string,
 *   countryCode?: string,
 *   lat?: float,
 *   lon?: float,
 *   googlePlaceId?: string
 * }
 * @phpstan-type CountryLocation array{
 *   value: string,
 *   name: string,
 *   type: 'INTER_COUNTRY',
 *   country: string,
 *   countryCode: string
 * }
 * @phpstan-type StateLocation array{
 *   value: string,
 *   name: string,
 *   type: 'INTER_STATE',
 *   state: string,
 *   country: string,
 *   countryCode: string
 * }
 * @phpstan-type CityLocation array{
 *   locationId?: string,
 *   value: string,
 *   country: string,
 *   countryCode: string,
 *   lat?: float,
 *   lon?: float,
 *   lgaOrCity?: string,
 *   state?: string
 * }
 * @phpstan-type FleetType array{id: string, name: string, icon?: string|null, description?: string|null}
 * @phpstan-type PricingResponse array{distance: DistanceInfo, routeType: string, costs: array<string, mixed>}
 * @phpstan-type RouteDataResponse array{
 *   distance: DistanceInfo,
 *   routeType: string,
 *   origin: GeoLocation,
 *   destination: GeoLocation
 * }
 * Package weight unit: 1 t = 1000 kg; 1 l counts as 0.98 kg.
 * @phpstan-type PackageWeightUnit 'kg'|'g'|'lb'|'t'|'l'
 * The `weight` of a createOrUpdatePackage body (required on create). Package
 * `size` was removed in API 3.0.0: a body carrying it is 400 PACKAGE_SIZE_REMOVED.
 * @phpstan-type PackageWeightInput array{value: string|float, unit: PackageWeightUnit}
 * The weight as entered; kg (an estimate) when no unit was stored.
 * @phpstan-type PackageWeightDetail array{kg: string, display: array{value: string, unit: PackageWeightUnit}}
 * @phpstan-type DeliveryPackage array{
 *   id: string,
 *   name: string,
 *   quantity: int,
 *   weight: float|string,
 *   weightDetail?: PackageWeightDetail,
 *   value: float|string,
 *   valueDisplay?: DisplayMoney
 * }
 * Server enums; the API can add values, so each also accepts any string.
 * @phpstan-type DeliveryType 'P2P'|'ORDER'|'ERRAND'|string
 * @phpstan-type RouteType 'INTER_CITY'|'INTER_STATE'|'INTER_REGION'|'INTER_COUNTRY'|'INTER_CONTINENT'|string
 * @phpstan-type DeliveryStatus 'REQUEST_CREATED'|'ASSIGNING'|'REASSIGNING'|'PACKAGE_ASSIGNED'|'AWAITING_COLLECTION'|'PACKAGE_COLLECTED'|'IN_TRANSIT'|'DELIVERED'|'CANCELLED'|'ORDER_ASSIGNED'|'ORDER_CONFIRMED'|'ORDER_COLLECTED'|'AWAITING_CONFIRMATION'|string
 * @phpstan-type DeliverySummary array{
 *   id: string,
 *   trackingId: string,
 *   status: DeliveryStatus,
 *   type?: DeliveryType,
 *   routeType?: RouteType,
 *   deliveryFee?: float|string,
 *   origin?: GeoLocation,
 *   destination?: GeoLocation
 * }
 * @phpstan-type DeliveryDetail DeliverySummary&array{
 *   deliverySteps?: list<array<string, mixed>>,
 *   proofs?: list<array<string, mixed>>,
 *   fleetType?: FleetType,
 *   p2pDelivery?: array<string, mixed>,
 *   courier?: array<string, mixed>,
 *   engine?: DeliveryEngine,
 *   stops?: list<DeliveryStop>,
 *   planVersion?: int|null,
 *   outcome?: DropOutcome|null
 * }
 * What was taken from one wallet: `amount` in its own currency, `covers` in the delivery's.
 * @phpstan-type DeliveryRequestDebit array{amount: MoneyWire, covers: MoneyWire}
 * Your part of the payment of createDeliveryRequest (the recipient's is in `deliveryFee.recipient`).
 * A retry with the same idempotency key can leave out every key but `status`. `PAID` also when you
 * owe nothing; `PENDING`: the CHECKOUT is not paid yet. `method` is how the delivery was paid: a
 * retry leaves it out when you owed nothing. `due` is your part of the fee. `packageValue` is there
 * with `payPackageValue`.
 * @phpstan-type DeliveryRequestPayment array{
 *   status: 'PAID'|'PENDING'|string,
 *   method?: 'WALLET'|'CHECKOUT'|string,
 *   walletChannel?: 'MERCHANT'|string,
 *   reference?: string,
 *   due?: MoneyWire,
 *   debits?: list<DeliveryRequestDebit>,
 *   packageValue?: array{amount: MoneyWire, debits: list<DeliveryRequestDebit>}
 * }
 * `engine`, `payment` and `quote` are absent when `externalReference` matched an older delivery.
 * `quote.total` is the whole delivery fee, whoever pays it.
 * @phpstan-type CreateDeliveryResponse array{
 *   id: string,
 *   status: string,
 *   totalWeight?: float|string,
 *   totalValue?: float|string,
 *   deliveryId?: string,
 *   delivery?: DeliverySummary,
 *   processor?: string,
 *   reference?: string,
 *   charge_currency?: string,
 *   charge_amount?: float,
 *   authorization_url?: string,
 *   checkout_url?: string,
 *   engine?: 'V2'|string,
 *   payment?: DeliveryRequestPayment,
 *   quote?: array{total: MoneyWire|null}
 * }
 * @phpstan-type CancelDeliveryResponse array{delivery: array{id: string}}
 * Where the new pickup link went (ignore a value you don't know), and when it stops working.
 * @phpstan-type ResendCollectionLinkResponse array{sentTo: list<'SMS'|'WHATSAPP'|'EMAIL'|string>, expiresAt: string}
 * @phpstan-type MerchantWallet array{
 *   id: string,
 *   currencyCode: string,
 *   balance: string,
 *   balanceDisplay?: DisplayMoney
 * }
 * @phpstan-type PaymentCheckoutResponse array{
 *   processor: string,
 *   reference: string,
 *   charge_currency: string,
 *   charge_amount: float,
 *   authorization_url?: string,
 *   checkout_url?: string,
 *   credit?: MinorAmount|null
 * }
 * Money as whole minor units in a text. Not `MoneyWire`, whose field is `amountMinor`.
 * @phpstan-type MinorAmount array{minor: string, currency: string}
 * One entry per image, in the order sent: its address, or why it was not saved.
 * @phpstan-type UploadImagesResponse array{urls: list<string|array{error: string}>}
 * @phpstan-type StoreProfile array{id: string, name: string, tag: string}
 * @phpstan-type AccountSummary array{
 *   userId: string,
 *   countryCode: string,
 *   displayCurrency: string,
 *   merchantWalletCurrencyCode: string,
 *   storeProfile: StoreProfile|null
 * }
 * @phpstan-type ExchangeRateResponse array{from: string, to: string, rate: float, isStale?: bool}
 * @phpstan-type ConvertCurrencyResponse array{
 *   from: string,
 *   to: string,
 *   amount: float,
 *   convertedAmount: float,
 *   rate: float
 * }
 * @phpstan-type PaginatedMeta array{total: int, page: int, limit: int, totalPages: int}
 * @phpstan-type ListDeliveriesResponse array{data: list<DeliveryListItem>, meta: PaginatedMeta}
 * @phpstan-type WebhookEnvelope array{event: string, data: array<string, mixed>}
 *
 * Multi-stop money: integer minor units in a string (see Waysdrop\Money).
 * @phpstan-type MoneyWire array{amountMinor: string, currency: string}
 * @phpstan-type MoneyInput array{amountMinor: string, currency: string}
 *
 * Multi-stop request shapes. Arrays are sent as given; the either/or rules are in the
 * method docblocks of Client::quoteMultiStopDelivery() and createMultiStopDelivery().
 * @phpstan-type ClientRef string
 * @phpstan-type AddressPinSource 'CONFIRMED_PIN'|'GPS'|'PLACE'|'GEOCODE'
 * @phpstan-type StopAddressInput array{
 *   id?: string,
 *   address?: string,
 *   floor?: string,
 *   lat?: float,
 *   lon?: float,
 *   googlePlaceId?: string,
 *   pinSource?: AddressPinSource,
 *   gpsAccuracyM?: int,
 *   gpsFixAt?: string,
 *   landmark?: string|null,
 *   deliveryInstructions?: string|null,
 *   contactName?: string,
 *   contactPhone?: string,
 *   contactEmail?: string,
 *   additionalNote?: string
 * }
 * @phpstan-type StopContact array{name?: string, phone?: string}
 * @phpstan-type RecipientContact array{name?: string, phone?: string, shareTracking?: bool}
 * @phpstan-type PickupPackageInput array{ref: ClientRef, packageId: string}
 * @phpstan-type PickupInput array{
 *   ref: ClientRef,
 *   address: StopAddressInput,
 *   contact?: StopContact,
 *   packages: list<PickupPackageInput>,
 *   windowStart?: string,
 *   windowEnd?: string
 * }
 * @phpstan-type DropoffPayOnDeliveryInput array{amount: MoneyInput, remitTo?: 'MY_WALLET'|'COURIER_WALLET'}
 * @phpstan-type DeliverySlotInput array{date: string, window: string}
 * @phpstan-type UrgencyType 'PRIORITY'|'STANDARD'|'SCHEDULED'
 * SCHEDULED always with a slot; the others never.
 * @phpstan-type DeliveryTiming array{urgency?: 'PRIORITY'|'STANDARD'}|array{urgency: 'SCHEDULED', slot: DeliverySlotInput}
 * @phpstan-type CourierChoice array{mode: 'ANYONE'}|array{mode: 'SAVED', courierProfileIds?: list<string>}|array{mode: 'COMPANY', companyProfileId: string}|array{mode: 'SPECIFIC', courierProfileId: string}
 * @phpstan-type DropoffInput array{
 *   address: StopAddressInput,
 *   recipient?: RecipientContact,
 *   packageRefs: list<ClientRef>,
 *   payOnDelivery?: DropoffPayOnDeliveryInput,
 *   windowStart?: string,
 *   windowEnd?: string,
 *   fleetTypeId?: string,
 *   courier?: CourierChoice
 * }&DeliveryTiming
 * @phpstan-type DeliveryStopsRequest array{
 *   pickups: list<PickupInput>,
 *   dropoffs: list<DropoffInput>,
 *   keepOrder?: bool,
 *   fleetTypeId?: string,
 *   timeZone?: string,
 *   feePayer?: 'CREATOR'|'RECIPIENT'|'SPLIT',
 *   courier?: CourierChoice
 * }&DeliveryTiming
 * @phpstan-type CreateFromQuote array{quoteId: string}
 * @phpstan-type CreateFromStops DeliveryStopsRequest
 * Leave `callbackUrl` out. Only pages of Waysdrop itself are accepted (400 otherwise).
 * @phpstan-type MultiStopPaymentInput array{payment: array{method: 'WALLET', walletCurrency?: string}}|array{payment: array{method: 'CHECKOUT'}, callbackUrl?: string}
 * @phpstan-type MultiStopCreateOptions array{
 *   externalReference?: string,
 *   note?: string,
 *   requireCollectionProofCode?: bool,
 *   requireDeliveryProofCode?: bool,
 *   notifyRecipients?: bool
 * }
 * @phpstan-type CreateMultiStopDelivery (CreateFromQuote|CreateFromStops)&MultiStopPaymentInput&MultiStopCreateOptions
 *
 * Multi-stop quote (response of the quote route). The quote address uses `lng`; delivery reads use `lon`.
 * @phpstan-type QuoteStopAddress array{addressLine1: string, floor?: string, lat: float, lng: float, landmark?: string}
 * @phpstan-type QuoteStopBase array{
 *   ref: string,
 *   position: int,
 *   status: 'PENDING',
 *   inputRef?: string,
 *   address: QuoteStopAddress,
 *   windowStart?: string,
 *   windowEnd?: string,
 *   serviceS: int,
 *   packageIds: list<string>
 * }
 * An unknown kind keeps the base fields.
 * @phpstan-type QuoteStop (QuoteStopBase&array{kind: 'PICKUP'})|(QuoteStopBase&array{kind: 'DROPOFF', pickupRefs: list<string>, feeShare: MoneyWire})|(QuoteStopBase&array{kind: 'RETURN', pickupRefs: list<string>})|(QuoteStopBase&array{kind: string})
 * @phpstan-type QuoteLeg array{seq: int, fromRef: string, toRef: string, distanceM: int, durationS: int, source: string}
 * @phpstan-type QuotePlan array{
 *   version: int,
 *   algorithm: string,
 *   stops: list<QuoteStop>,
 *   legs: list<QuoteLeg>,
 *   totalDistanceM: int,
 *   etaS: int,
 *   degraded: bool,
 *   optimizedSavingsM?: int
 * }
 * @phpstan-type PriceLine array{
 *   code: 'DISTANCE'|'EXTRA_STOPS'|'WEIGHT'|'SURCHARGE'|'PROMO'|'PACKAGE_HANDLING'|'PRIORITY'|string,
 *   label: string,
 *   amount: MoneyWire
 * }
 * @phpstan-type MultiStopQuote array{
 *   quoteId: string,
 *   expiresAt: string,
 *   currency: string,
 *   routeType: RouteType,
 *   fleetTypeId: string|null,
 *   urgency: UrgencyType|null,
 *   slot: array{date: string, window: string, timeZone?: string}|null,
 *   plan: QuotePlan,
 *   priceLines: list<PriceLine>,
 *   total: MoneyWire,
 *   perStopShare: list<array{ref: string, amount: MoneyWire}>,
 *   courier: array{matching: 'ANYONE'|'SPECIFIC'|'MERCHANT_SPECIAL_COURIERS'|string, courierProfileIds: list<string>},
 *   feePayer: array{payer: 'CREATOR'|'RECIPIENT'|'SPLIT', creatorDue: MoneyWire, recipientDue: MoneyWire}
 * }
 *
 * Delivery reads and the create result.
 * @phpstan-type DeliveryEngine 'V2'|'LEGACY'
 * @phpstan-type DropOutcome 'ALL'|'SOME'|'NONE'
 * Who brings a delivery: data.object.method of a delivery.* webhook. With 'store' the store
 * brings the order itself: courier is null and delivery.assigned is not sent. null is a store
 * order not accepted yet, one the shopper collects, or one from before this field.
 * @phpstan-type DeliveryMethod 'courier'|'warehouse'|'store'|string
 * Every key is optional (getDelivery drops `city`; webhooks include it).
 * @phpstan-type DeliveryStopAddress array{
 *   id?: string,
 *   label?: string|null,
 *   addressLine1?: string,
 *   addressLine2?: string|null,
 *   floor?: string|null,
 *   city?: string|null,
 *   state?: string|null,
 *   region?: string|null,
 *   country?: string|null,
 *   countryCode?: string|null,
 *   zipCode?: string|null,
 *   lat?: float|null,
 *   lon?: float|null,
 *   contactName?: string|null,
 *   contactPhone?: string|null,
 *   contactEmail?: string|null,
 *   note?: string|null
 * }
 * One stop of a V2 delivery (also data.object of delivery.stop.* v2 webhooks). `sequence` is
 * the stop number, not the visiting order: the array order is.
 * @phpstan-type DeliveryStop array{
 *   object: 'delivery_stop',
 *   id: string,
 *   deliveryId: string,
 *   trackingId: string|null,
 *   sequence: int,
 *   kind: 'PICKUP'|'DROPOFF'|'RETURN'|'HANDOVER'|string,
 *   status: 'PENDING'|'EN_ROUTE'|'ARRIVED'|'COMPLETED'|'FAILED'|'SKIPPED'|'CANCELLED'|string,
 *   address: DeliveryStopAddress|null,
 *   arrivedAt: string|null,
 *   completedAt: string|null,
 *   failedReason: 'RECIPIENT_UNREACHABLE'|'ADDRESS_NOT_FOUND'|'RECIPIENT_REFUSED'|'ACCESS_DENIED'|'UNSAFE'|'OTHER'|string|null
 * }
 * A row of GET /api/deliveries.
 * @phpstan-type DeliveryListItem array{
 *   id: string,
 *   trackingId: string|null,
 *   status: DeliveryStatus,
 *   type: DeliveryType,
 *   createdAt: string,
 *   deliveryFee: string,
 *   deliveryFeeDisplay: DisplayMoney,
 *   p2pDelivery: array{id: string, totalValue: string, totalValueDisplay: DisplayMoney}|null,
 *   engine: DeliveryEngine,
 *   stopCount: int
 * }
 * `fx.source` is deprecated (Waysdrop's own name for where the rate came from): it is still sent,
 * don't use it.
 * @phpstan-type WalletDebit array{
 *   amount: MoneyWire,
 *   covers: MoneyWire,
 *   fx: array{rateUsdToLocal: string|null, source: string|null, capturedAt: string|null}
 * }
 * All keys optional, snake_case as the API sends them.
 * @phpstan-type HostedCheckoutSession array{
 *   reference?: string,
 *   checkout_url?: string,
 *   authorization_url?: string,
 *   access_code?: string,
 *   processor?: 'PAYSTACK'|'NOMBA'|'STRIPE'|string,
 *   charge_currency?: string,
 *   charge_amount?: float|int,
 *   amount_usd?: float|int
 * }
 * Every key but `status` is optional: a replay after 24 h returns only `status` (and `debits`).
 * @phpstan-type MultiStopPayment array{
 *   status: 'PAID',
 *   reference?: string,
 *   payer?: string,
 *   due?: MoneyWire,
 *   packageValue?: array{amount: MoneyWire, debits: list<WalletDebit>},
 *   debits?: list<WalletDebit>,
 *   walletChannel?: 'MERCHANT'|'PRIMARY'
 * }|array{
 *   status: 'PENDING',
 *   reference?: string,
 *   payer?: string,
 *   due?: MoneyWire,
 *   packageValue?: array{amount: MoneyWire, debits: list<WalletDebit>},
 *   checkoutUrl?: string|null,
 *   hostedCheckout?: HostedCheckoutSession
 * }
 * @phpstan-type RecipientPayment array{status: 'PENDING'|'PAID'|'EXPIRED'|'FAILED', amount: MoneyWire, checkoutUrl: string|null}
 * `payment` and `recipient` are null when externalReference matched a delivery you already made.
 * @phpstan-type MultiStopDeliveryResult array{engine: 'V2', delivery: DeliveryDetail, payment: MultiStopPayment, recipient: RecipientPayment|null}|array{engine: DeliveryEngine, delivery: DeliveryDetail, payment: null, recipient: null}
 */
final class ResponseTypes
{
}
