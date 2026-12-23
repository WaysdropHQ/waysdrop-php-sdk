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
 * @phpstan-import-type DeliveryStopsRequest from Types\ResponseTypes
 * @phpstan-import-type CreateMultiStopDelivery from Types\ResponseTypes
 * @phpstan-import-type MultiStopQuote from Types\ResponseTypes
 * @phpstan-import-type MultiStopDeliveryResult from Types\ResponseTypes
 */
final class Client
{
    /**
     * The Storefront API (`/api/stores`): sell your own stores on your own site. Secret key only.
     * Its routes never take the client's display currency: pass `currency` where a call has it.
     */
    public readonly Storefront\Storefront $storefront;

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
        $this->storefront = new Storefront\Storefront($this->storefrontSend(...));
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

    /**
     * Create a delivery (`POST /api/request`). `$idempotencyKey` (optional,
     * `^[A-Za-z0-9_.:-]{1,255}$`, checked before any request) makes a retry safe: use one per
     * delivery and send the same one on every retry. A repeat returns the first delivery and
     * charges nothing again; without a key every call creates one.
     *
     * @return CreateDeliveryResponse
     * @throws \InvalidArgumentException when the idempotency key is malformed (nothing is sent)
     */
    public function createDeliveryRequest(array $body, ?string $currency = null, ?string $idempotencyKey = null): mixed
    {
        return $this->request(
            'POST',
            'api/request',
            body: $this->withCurrency($body, $currency),
            query: $this->currencyQuery($currency),
            headers: $idempotencyKey === null ? [] : Storefront\Request::keyHeaders($idempotencyKey),
        );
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
        return $this->get('api/deliveries/' . rawurlencode($deliveryId), $this->currencyQuery($currency));
    }

    /**
     * Price up to 10 pickups and 20 drop-offs as one delivery (`POST /api/deliveries/quote`).
     * Free. Sends the body as given: no currency in the query or the body, no idempotency key.
     *
     * Either/or rules (not checked here): `urgency: 'SCHEDULED'` always comes with a `slot`
     * and the other urgencies never do; each `courier` carries the id its `mode` needs. The
     * quote checks phones only on drop-offs with `payOnDelivery`; the create checks them all.
     *
     * @param DeliveryStopsRequest $body
     * @return MultiStopQuote
     */
    public function quoteMultiStopDelivery(array $body): array
    {
        /** @var MultiStopQuote */
        return $this->request('POST', 'api/deliveries/quote', body: $body);
    }

    /**
     * Book a quote (`quoteId`) or the stops (`pickups` + `dropoffs`) (`POST /api/deliveries`).
     *
     * `$idempotencyKey` is required (`^[A-Za-z0-9_.:-]{1,255}$`, checked before any request):
     * use one per booking and reuse it on every retry. `$currency` goes in the query (else the
     * client's display currency); the body never carries a currency.
     *
     * Either/or rules (not checked here): send `quoteId` OR the stops, and beside `quoteId`
     * none of `pickups`, `dropoffs`, `keepOrder`, `fleetTypeId`, `urgency`, `slot`, `timeZone`,
     * `feePayer` or `courier`; `payment.method` `WALLET` may carry `walletCurrency` and never
     * `callbackUrl`, `CHECKOUT` never `walletCurrency`; `SCHEDULED` always with a `slot`.
     * `requireDeliveryProofCode: false` is ignored when any drop-off has `payOnDelivery`.
     * A 422 `RECIPIENT_PHONE_REQUIRED` throws `RecipientPhoneRequiredException`.
     *
     * @param CreateMultiStopDelivery $body
     * @return MultiStopDeliveryResult
     * @throws \InvalidArgumentException when the idempotency key is malformed (nothing is sent)
     */
    public function createMultiStopDelivery(array $body, string $idempotencyKey, ?string $currency = null): array
    {
        if (preg_match('/^[A-Za-z0-9_.:-]{1,255}$/D', $idempotencyKey) !== 1) {
            throw new \InvalidArgumentException('idempotencyKey must match ^[A-Za-z0-9_.:-]{1,255}$');
        }
        /** @var MultiStopDeliveryResult */
        return $this->request(
            'POST',
            'api/deliveries',
            body: $body,
            query: $this->currencyQuery($currency),
            headers: ['Idempotency-Key' => $idempotencyKey],
        );
    }

    /** @return array<string, mixed> */
    public function getPaymentByExternalReference(string $externalReference): mixed
    {
        $encoded = rawurlencode($externalReference);
        return $this->get("api/payments/by-external-reference/{$encoded}");
    }

    /**
     * The transport of `$client->storefront`: the query is a ready string (a repeated name
     * stays repeated) and the display currency is never added.
     *
     * @param array<string, mixed>|\stdClass $body An empty array sends no body; an empty object sends `{}`
     * @param array<string, string> $headers
     */
    private function storefrontSend(string $method, string $path, string $query, array|\stdClass $body, array $headers): mixed
    {
        return $this->request($method, $path, body: $body, query: $query, headers: $headers);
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

    /**
     * @param array<string, mixed>|\stdClass $body
     * @param array<string, mixed>|string $query A ready query string is sent as is
     * @param array<string, string> $headers Per-request headers; `api-key` and `Accept` are never overridden
     */
    private function request(string $method, string $path, array|\stdClass $body = [], array|string $query = [], array $headers = []): mixed
    {
        $options = [];
        foreach ($headers as $name => $value) {
            if (!in_array(strtolower($name), ['api-key', 'accept'], true)) {
                $options['headers'][$name] = $value;
            }
        }
        if ($body !== []) {
            $options['json'] = $body;
        }
        if ($query !== [] && $query !== '') {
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
        $details = is_array($data['details'] ?? null) ? $data['details'] : null;
        $retryAfter = $response->getHeaderLine('Retry-After');
        $args = [
            $message,
            (int) ($data['statusCode'] ?? $response->getStatusCode()),
            $details,
            is_array($data['quota'] ?? null) ? $data['quota'] : null,
            is_string($data['path'] ?? null) ? $data['path'] : null,
            // Delta-seconds only; an HTTP-date is ignored.
            preg_match('/^[0-9]{1,6}$/D', $retryAfter) === 1 ? (int) $retryAfter : null,
        ];
        throw ($details['code'] ?? null) === 'RECIPIENT_PHONE_REQUIRED'
            ? new RecipientPhoneRequiredException(...$args)
            : new WaysdropException(...$args);
    }
}
