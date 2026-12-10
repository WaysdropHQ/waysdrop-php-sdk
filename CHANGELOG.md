# Changelog

## 2.1.0 (API 3.0.0)

- **Multi-stop deliveries:** `quoteMultiStopDelivery($body)` (`POST /api/deliveries/quote`) and `createMultiStopDelivery($body, $idempotencyKey, $currency = null)` (`POST /api/deliveries`, `Idempotency-Key` required and checked before any request). Request shapes (PHPStan, in `ResponseTypes`): a quote **or** stops, `WALLET` with `walletCurrency` or `CHECKOUT` with `callbackUrl`, `SCHEDULED` only with a `slot`, and a `CourierChoice` that requires each mode's id.
- **Typed errors:** `RecipientPhoneRequiredException` (422 `RECIPIENT_PHONE_REQUIRED`, with `$field`, `reason()` and `$dropoffIndex`), `WaysdropException::MULTI_STOP_ERROR_STATUS`, `WaysdropException::isCode($e, $code)`, and `WaysdropException::field()`, `reason()` and `$retryAfterSeconds` (from `Retry-After`; a new last constructor argument, so existing callers keep working).
- **Money:** `MoneyWire` / `MoneyInput` in integer minor units (strings), with `Money::parseMinorUnits` (returns the validated digit string, as PHP ints overflow) and `Money::minorUnits`.
- **Reads:** `DeliveryDetail` gains `engine`, and on `V2` `stops` (`DeliveryStop`, the same object as `delivery.stop.*` webhooks), `planVersion` and `outcome`. `ListDeliveriesResponse['data']` is now `list<DeliveryListItem>` (the summary the API returns, with `engine` and `stopCount`); it was typed as `list<DeliveryDetail>`. `getDelivery` percent-encodes the id.
- **Type fixes to match the server:** `DeliveryType` is `P2P | ORDER | ERRAND`; `RouteType` is the server's enum (`INTER_CITY`, `INTER_STATE`, `INTER_REGION`, `INTER_COUNTRY`, `INTER_CONTINENT`); `DeliveryStatus` has the server's thirteen values. They were plain `string`.
- **Breaking for subclass and `final` users:** `WaysdropException` is no longer `final`, so `RecipientPhoneRequiredException` can extend it.

## 2.0.0 (API 3.0.0)

- **Breaking:** package `size` is removed from `DeliveryPackage` (the API answers a body carrying it with `400 PACKAGE_SIZE_REMOVED`).
- `PackageWeightInput` (`weight: {value, unit}`, required on create; `kg`, `g`, `lb`, `t` or `l`) and `DeliveryPackage.weightDetail`.
- `WaysdropException::apiCode()`: the API's machine-readable code from `details.code`.

## 1.1.0

- OAuth namespace `Waysdrop\OAuth\Client` with PKCE helpers

## 1.0.1

- Comprehensive README with full API reference and examples

## 1.0.0

- Initial release: Partner API client (18 endpoints) + webhook verify/parse
- PHPStan response type aliases for all Partner API methods
