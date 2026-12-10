<?php

declare(strict_types=1);

namespace Waysdrop\Types;

/**
 * Partner API response shapes for static analysis and IDE autocomplete.
 *
 * @phpstan-type DisplayMoney array{usd: float, local?: array{currency: string, amount: float, symbol?: string}}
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
 * @phpstan-type DeliverySummary array{
 *   id: string,
 *   trackingId: string,
 *   status: string,
 *   type?: string,
 *   routeType?: string,
 *   deliveryFee?: float|string,
 *   origin?: GeoLocation,
 *   destination?: GeoLocation
 * }
 * @phpstan-type DeliveryDetail DeliverySummary&array{
 *   deliverySteps?: list<array<string, mixed>>,
 *   proofs?: list<array<string, mixed>>,
 *   fleetType?: FleetType,
 *   p2pDelivery?: array<string, mixed>,
 *   courier?: array<string, mixed>
 * }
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
 *   checkout_url?: string
 * }
 * @phpstan-type CancelDeliveryResponse array{delivery: array{id: string}}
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
 *   checkout_url?: string
 * }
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
 * @phpstan-type ListDeliveriesResponse array{data: list<DeliveryDetail>, meta: PaginatedMeta}
 * @phpstan-type WebhookEnvelope array{event: string, data: array<string, mixed>}
 */
final class ResponseTypes
{
}
