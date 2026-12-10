<?php

declare(strict_types=1);

namespace Waysdrop;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;

/**
 * @phpstan-import-type AccountSummary from Types\ResponseTypes
 * @phpstan-import-type CancelDeliveryResponse from Types\ResponseTypes
 * @phpstan-import-type CityLocation from Types\ResponseTypes
 * @phpstan-import-type ConvertCurrencyResponse from Types\ResponseTypes
 * @phpstan-import-type CountryLocation from Types\ResponseTypes
 * @phpstan-import-type CreateDeliveryResponse from Types\ResponseTypes
 * @phpstan-import-type DeliveryDetail from Types\ResponseTypes
 * @phpstan-import-type DeliveryPackage from Types\ResponseTypes
 * @phpstan-import-type PackageWeightInput from Types\ResponseTypes
 * @phpstan-import-type ExchangeRateResponse from Types\ResponseTypes
 * @phpstan-import-type FleetType from Types\ResponseTypes
 * @phpstan-import-type ListDeliveriesResponse from Types\ResponseTypes
 * @phpstan-import-type MerchantWallet from Types\ResponseTypes
 * @phpstan-import-type PaymentCheckoutResponse from Types\ResponseTypes
 * @phpstan-import-type PricingResponse from Types\ResponseTypes
 * @phpstan-import-type RouteDataResponse from Types\ResponseTypes
 * @phpstan-import-type StateLocation from Types\ResponseTypes
 */
final class Client
{
    private HttpClient $http;
    private string $displayCurrency;

    public function __construct(
        private readonly string $apiKey,
        ?string $baseUrl = null,
        private readonly ?string $correlationId = null,
        ?HttpClient $http = null,
        string $displayCurrency = '',
    ) {
        Util::validateApiKey($apiKey);
        $this->displayCurrency = $displayCurrency;
        $this->http = $http ?? new HttpClient([
            'base_uri' => rtrim($baseUrl ?? Util::inferBaseUrl($apiKey), '/') . '/',
            'timeout' => 30,
            'headers' => array_filter([
                'api-key' => $apiKey,
                'Accept' => 'application/json',
                'X-Correlation-Id' => $correlationId,
            ]),
        ]);
    }

    /** @return AccountSummary */
    public function getAccount(): mixed
    {
        return $this->get('api/account');
    }

    /** @return list<FleetType> */
    public function listFleetTypes(): mixed
    {
        return $this->get('api/fleet-types');
    }

    /** @return list<CountryLocation> */
    public function listCountries(?string $search = null, ?int $limit = null): mixed
    {
        return $this->get('api/countries', array_filter(['search' => $search, 'limit' => $limit]));
    }

    /** @return list<StateLocation> */
    public function listStates(?string $search = null, ?int $limit = null): mixed
    {
        return $this->get('api/states', array_filter(['search' => $search, 'limit' => $limit]));
    }

    /** @return list<CityLocation> */
    public function listCities(?string $search = null, ?int $limit = null): mixed
    {
        return $this->get('api/cities', array_filter(['search' => $search, 'limit' => $limit]));
    }

    /** @return RouteDataResponse */
    public function getRoute(array $origin, array $destination): mixed
    {
        return $this->post('api/route', ['origin' => $origin, 'destination' => $destination]);
    }

    /** @return PricingResponse */
    public function getPricing(array $body, ?string $currency = null): mixed
    {
        return $this->post('api/pricing', $this->withCurrency($body, $currency), $currency);
    }

    /** @return CreateDeliveryResponse */
    public function createDeliveryRequest(array $body, ?string $currency = null): mixed
    {
        return $this->post('api/request', $this->withCurrency($body, $currency), $currency);
    }

    /** @return CancelDeliveryResponse */
    public function cancelDeliveryRequest(string $deliveryId): mixed
    {
        return $this->post("api/request/{$deliveryId}/cancel", []);
    }

    /**
     * Create (`weight` {value, unit} required) or edit (`packageId`) a package.
     *
     * @param array{packageId?: string, name?: string, quantity?: int, weight?: PackageWeightInput, packageType?: string, description?: string|null, value?: float, inputCurrency?: string, image?: string} $body
     * @return DeliveryPackage
     */
    public function createOrUpdatePackage(array $body, ?string $currency = null): mixed
    {
        return $this->post('api/package', $this->withCurrency($body, $currency), $currency);
    }

    public function deletePackage(string $packageId): void
    {
        $this->request('DELETE', "api/package/{$packageId}");
    }

    /** @return list<DeliveryPackage> */
    public function listPackages(?string $currency = null): mixed
    {
        return $this->get('api/packages', $this->currencyQuery($currency));
    }

    /** @return MerchantWallet */
    public function getWallet(?string $currency = null): mixed
    {
        return $this->get('api/wallet', $this->currencyQuery($currency));
    }

    /** @return PaymentCheckoutResponse */
    public function createPaymentCheckout(array $body, ?string $currency = null): mixed
    {
        return $this->post('api/payments/checkout', $this->withCurrency($body, $currency), $currency);
    }

    /** @return ExchangeRateResponse */
    public function getExchangeRate(string $from, string $to): mixed
    {
        return $this->get('api/exchange-rate', ['from' => $from, 'to' => $to]);
    }

    /** @return ConvertCurrencyResponse */
    public function convertCurrency(float $amount, string $from, string $to): mixed
    {
        return $this->get('api/convert', ['amount' => $amount, 'from' => $from, 'to' => $to]);
    }

    /** @return ListDeliveriesResponse */
    public function listDeliveries(array $params = []): mixed
    {
        return $this->get('api/deliveries', $params);
    }

    /** @return DeliveryDetail */
    public function getDelivery(string $deliveryId, ?string $currency = null): mixed
    {
        return $this->get("api/deliveries/{$deliveryId}", $this->currencyQuery($currency));
    }

    /** @return array<string, mixed> */
    public function getPaymentByExternalReference(string $externalReference): mixed
    {
        $encoded = rawurlencode($externalReference);
        return $this->get("api/payments/by-external-reference/{$encoded}");
    }

    /** @param array<string, mixed> $query */
    private function get(string $path, array $query = []): mixed
    {
        return $this->request('GET', $path, query: $query);
    }

    /** @param array<string, mixed> $body */
    private function post(string $path, array $body, ?string $currency = null): mixed
    {
        return $this->request('POST', $path, body: $body, query: $this->currencyQuery($currency));
    }

    /** @param array<string, mixed> $body @param array<string, mixed> $query */
    private function request(string $method, string $path, array $body = [], array $query = []): mixed
    {
        $options = [];
        if ($body !== []) {
            $options['json'] = $body;
        }
        if ($query !== []) {
            $options['query'] = $query;
        }

        try {
            $response = $this->http->request($method, $path, $options);
        } catch (ClientException|ServerException $e) {
            $this->throwFromResponse($e->getResponse());
        }

        if ($response->getStatusCode() === 204) {
            return null;
        }

        /** @var array<string, mixed> $data */
        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        if (isset($data['success'], $data['data']) && $data['success'] === true) {
            return $data['data'];
        }

        return $data;
    }

    /** @param array<string, mixed> $body */
    private function withCurrency(array $body, ?string $currency): array
    {
        $c = $currency ?? $this->displayCurrency;
        if ($c !== '' && !isset($body['currency'])) {
            $body['currency'] = $c;
        }
        return $body;
    }

    /** @return array<string, string> */
    private function currencyQuery(?string $currency): array
    {
        $c = $currency ?? $this->displayCurrency;
        return $c !== '' ? ['currency' => $c] : [];
    }

    private function throwFromResponse(\Psr\Http\Message\ResponseInterface $response): never
    {
        /** @var array<string, mixed> $data */
        $data = json_decode((string) $response->getBody(), true) ?: [];
        $message = is_string($data['message'] ?? null) ? $data['message'] : $response->getReasonPhrase();
        throw new WaysdropException(
            $message,
            (int) ($data['statusCode'] ?? $response->getStatusCode()),
            is_array($data['details'] ?? null) ? $data['details'] : null,
            is_array($data['quota'] ?? null) ? $data['quota'] : null,
            is_string($data['path'] ?? null) ? $data['path'] : null,
        );
    }
}
