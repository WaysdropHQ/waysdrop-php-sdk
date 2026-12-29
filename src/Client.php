<?php

declare(strict_types=1);

namespace Waysdrop;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ServerException;
use Waysdrop\Internal\Hidden;
use Waysdrop\Internal\HttpSafety;

/**
 * @phpstan-import-type AccountSummary from Types\ResponseTypes
 * @phpstan-import-type CancelDeliveryResponse from Types\ResponseTypes
 * @phpstan-import-type ResendCollectionLinkResponse from Types\ResponseTypes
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
 * @phpstan-import-type UploadImagesResponse from Types\ResponseTypes
 */
final class Client
{
    private const TIMEOUT_SECONDS = 30;

    /**
     * The Storefront API (`/api/stores`): sell your own stores on your own site. Secret key only.
     * Its routes never take the client's display currency: pass `currency` where a call has it.
     */
    public readonly Storefront\Storefront $storefront;

    /**
     * Webhook setup (`/v2/webhooks`): where Waysdrop sends events. Secret key only. Its routes
     * never take the client's display currency. `Waysdrop\Webhooks` checks what you receive.
     */
    public readonly WebhookEndpoints\WebhookEndpoints $webhooks;

    /** @var Hidden<HttpClient> a client of your own can carry the key in its settings */
    private Hidden $http;
    /** @var Hidden<string>|null null with your own `$http`, which sends its own headers */
    private ?Hidden $key;
    private string $displayCurrency;

    public function __construct(
        #[\SensitiveParameter] string $apiKey,
        ?string $baseUrl = null,
        private readonly ?string $correlationId = null,
        ?HttpClient $http = null,
        string $displayCurrency = '',
    ) {
        $key = new Hidden($apiKey);
        // So that no error from here on can show it, also before PHP 8.2.
        $apiKey = '';
        Util::validateApiKey($key->value());
        $this->displayCurrency = $displayCurrency;
        $this->key = $http === null ? $key : null;
        $this->http = new Hidden($http ?? new HttpClient([
            'base_uri' => HttpSafety::baseUrl($baseUrl ?? Util::inferBaseUrl($key->value()), 'baseUrl') . '/',
            'timeout' => self::TIMEOUT_SECONDS,
            'headers' => array_filter([
                'Accept' => 'application/json',
                'X-Correlation-Id' => $correlationId,
            ]),
        ]));
        $this->storefront = new Storefront\Storefront($this->storefrontSend(...));
        $this->webhooks = new WebhookEndpoints\WebhookEndpoints($this->storefrontSend(...));
    }

    /**
     * What `var_dump` and `print_r` show: never the key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['apiKey' => '[hidden]', 'displayCurrency' => $this->displayCurrency, 'correlationId' => $this->correlationId];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A Waysdrop client holds your API key and cannot be serialised. Make a new one where you need it.');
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
     * `^[A-Za-z0-9_.:-]{1,255}$`, checked before any request) makes a retry safe: use a new key
     * for each delivery, and the same key with the same body on every retry of it. You then get
     * the first delivery back and are charged once. The same key with another body is a 409
     * `IDEMPOTENCY_KEY_REUSED`: nothing is created or charged. Without a key, every call creates
     * a delivery.
     *
     * A new delivery's answer has `engine`, `payment` (your part) and `quote` (the whole fee);
     * they are absent when `externalReference` matched an older delivery. Only this call answers
     * the codes of `ErrorCodes::DELIVERY_REQUEST`.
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
        return $this->post('api/request/' . Storefront\Request::seg($deliveryId) . '/cancel', []);
    }

    /**
     * Send the pickup contact a new link to confirm the courier's code
     * (`POST /api/deliveries/{deliveryId}/collection-link`); the old link stops working. For your
     * own deliveries. 1 a minute and 5 a day per pickup; each success is billed.
     *
     * The codes are `ErrorCodes::COLLECTION_LINK`. On `COLLECTION_NOT_READY` no courier has the
     * delivery yet: the link is sent by itself once one takes it. On `COLLECTION_LINK_NOT_NEEDED`,
     * `$e->reason()` is `FINISHED`, `NO_LINK_USED` or `NO_CONTACT`. On `COLLECTION_LINK_LIMIT`
     * wait `$e->retryAfterSeconds`.
     *
     * @return ResendCollectionLinkResponse
     */
    public function resendCollectionLink(string $deliveryId): array
    {
        /** @var ResendCollectionLinkResponse */
        return $this->request('POST', 'api/deliveries/' . Storefront\Request::seg($deliveryId) . '/collection-link');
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
        $this->request('DELETE', 'api/package/' . Storefront\Request::seg($packageId));
    }

    /**
     * Upload photos of packages (`POST /file/bulk-upload`): 1 to 7 images of up to 9 MB each, as
     * JPG, PNG, WebP, GIF or AVIF. An image is its bytes, an open stream (`fopen`), a PSR-7
     * stream or `new \SplFileInfo($path)`. `urls` has one entry per image, in your order; one
     * that could not be saved is `['error' => 'UPLOAD_FAILED']`. One billed call, however many
     * images it has.
     *
     * @param list<string|resource|\Psr\Http\Message\StreamInterface|\SplFileInfo> $files
     * @return UploadImagesResponse
     * @throws \InvalidArgumentException for a wrong file or number of files (nothing is sent)
     */
    public function uploadImages(#[\SensitiveParameter] array $files): array
    {
        ['body' => $form, 'contentType' => $contentType] = Internal\ImageFile::form($files);
        /** @var UploadImagesResponse */
        return $this->request('POST', 'file/bulk-upload', query: ['use' => 'delivery'], headers: ['Content-Type' => $contentType], raw: $form);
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
        return $this->get('api/deliveries/' . Storefront\Request::seg($deliveryId), $this->currencyQuery($currency));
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
     * use one per booking and reuse it on every retry. The same key with another body is a 409
     * `IDEMPOTENCY_KEY_REUSED`: use a new key for a new booking. `$currency` goes in the query
     * (else the client's display currency); the body never carries a currency.
     *
     * Either/or rules (not checked here): send `quoteId` OR the stops, and beside `quoteId`
     * none of `pickups`, `dropoffs`, `keepOrder`, `fleetTypeId`, `urgency`, `slot`, `timeZone`,
     * `feePayer` or `courier`; `payment.method` `WALLET` may carry `walletCurrency` and never
     * `callbackUrl`, `CHECKOUT` never `walletCurrency`; `SCHEDULED` always with a `slot`.
     * `requireDeliveryProofCode: false` is ignored when any drop-off has `payOnDelivery`.
     * Leave `callbackUrl` out. Only pages of Waysdrop itself are accepted (400 otherwise).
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
        $encoded = Storefront\Request::seg($externalReference);
        return $this->get("api/payments/by-external-reference/{$encoded}");
    }

    /**
     * The transport of `$client->storefront` and `$client->webhooks`: the query is a ready string
     * (a repeated name stays repeated) and the display currency is never added.
     *
     * @param array<string, mixed>|\stdClass $body An empty array sends no body; an empty object sends `{}`
     * @param array<string, string> $headers
     */
    private function storefrontSend(string $method, string $path, string $query, #[\SensitiveParameter] array|\stdClass $body, #[\SensitiveParameter] array $headers): mixed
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
     * @param string|null $raw A body that is not JSON, sent instead of `$body`. Its `Content-Type` goes in `$headers`
     */
    private function request(string $method, string $path, #[\SensitiveParameter] array|\stdClass $body = [], array|string $query = [], #[\SensitiveParameter] array $headers = [], #[\SensitiveParameter] ?string $raw = null): mixed
    {
        // Followed, a redirect would carry the key to another address.
        $options = ['allow_redirects' => false];
        foreach ($headers as $name => $value) {
            if (!in_array(strtolower($name), ['api-key', 'accept'], true)) {
                $options['headers'][$name] = $value;
            }
        }
        if ($this->key !== null) {
            $options['headers']['api-key'] = $this->key->value();
        }
        $http = $this->http->value();
        // A client of your own with no time limit: no call may wait for ever.
        $options += HttpSafety::timeLimit($http, self::TIMEOUT_SECONDS);
        if ($raw !== null) {
            $options['body'] = $raw;
        } elseif ($body !== []) {
            $options['json'] = $body;
        }
        if ($query !== [] && $query !== '') {
            $options['query'] = $query;
        }

        try {
            $response = $http->request($method, $path, $options);
        } catch (ClientException|ServerException $e) {
            $this->throwFromResponse($e->getResponse());
        } catch (ConnectException|RequestException $e) {
            // The same class as before, but its request no longer holds the key.
            throw HttpSafety::rebuild(...HttpSafety::parts($e));
        }

        $status = $response->getStatusCode();
        if ($status === 204) {
            return null;
        }
        // A client of your own can have `http_errors` off: a refusal is still an error.
        if ($status >= 400) {
            $this->throwFromResponse($response);
        }
        if ($status >= 300) {
            throw self::unreadable($response, "The answer is a redirect (status {$status}). It is not followed, because your key would go along.");
        }

        /** @var mixed $data */
        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data)) {
            // A proxy's page, or nothing at all. Its text is not repeated.
            throw self::unreadable($response, self::notOurAnswer($status));
        }

        if (isset($data['success'], $data['data']) && $data['success'] === true) {
            return $data['data'];
        }

        return $data;
    }

    private static function notOurAnswer(int $status): string
    {
        return "The answer (status {$status}) is not from the Waysdrop API.";
    }

    /** A redirect, or a body that is not JSON: only the headers can be read. */
    private static function unreadable(#[\SensitiveParameter] \Psr\Http\Message\ResponseInterface $response, string $message): WaysdropException
    {
        return new WaysdropException(
            $message,
            $response->getStatusCode(),
            retryAfterSeconds: self::retryAfterSeconds($response),
            correlationId: self::correlationHeader($response),
        );
    }

    /** `Retry-After` in delta-seconds; an HTTP-date is ignored. */
    private static function retryAfterSeconds(#[\SensitiveParameter] \Psr\Http\Message\ResponseInterface $response): ?int
    {
        $value = $response->getHeaderLine('Retry-After');
        return preg_match('/^[0-9]{1,6}$/D', $value) === 1 ? (int) $value : null;
    }

    private static function correlationHeader(#[\SensitiveParameter] \Psr\Http\Message\ResponseInterface $response): ?string
    {
        $value = $response->getHeaderLine('X-Correlation-Id');
        return $value !== '' ? $value : null;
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

    private function throwFromResponse(#[\SensitiveParameter] \Psr\Http\Message\ResponseInterface $response): never
    {
        /** @var mixed $decoded */
        $decoded = json_decode((string) $response->getBody(), true);
        /** @var array<string, mixed> $data */
        $data = is_array($decoded) ? $decoded : [];
        $fallback = is_array($decoded) ? $response->getReasonPhrase() : self::notOurAnswer($response->getStatusCode());
        $message = is_string($data['message'] ?? null) ? $data['message'] : $fallback;
        $details = is_array($data['details'] ?? null) ? $data['details'] : null;
        // `/v2/*` lists the wrong fields beside `details`, and keeps the quota inside it.
        $errors = $data['errors'] ?? null;
        if (is_array($errors) && array_is_list($errors) && !isset($details['errors'])) {
            $details = array_merge($details ?? [], ['errors' => $errors]);
        }
        $quota = $data['quota'] ?? $details['quota'] ?? null;
        $correlationId = is_string($data['correlationId'] ?? null) && $data['correlationId'] !== ''
            ? $data['correlationId']
            : self::correlationHeader($response);
        $args = [
            $message,
            (int) ($data['statusCode'] ?? $response->getStatusCode()),
            $details,
            is_array($quota) ? $quota : null,
            is_string($data['path'] ?? null) ? $data['path'] : null,
            self::retryAfterSeconds($response),
            $correlationId,
        ];
        throw ($details['code'] ?? null) === 'RECIPIENT_PHONE_REQUIRED'
            ? new RecipientPhoneRequiredException(...$args)
            : new WaysdropException(...$args);
    }
}
