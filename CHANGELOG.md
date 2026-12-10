# Changelog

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
