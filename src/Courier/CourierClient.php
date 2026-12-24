<?php

declare(strict_types=1);

namespace Waysdrop\Courier;

use GuzzleHttp\ClientInterface;
use Waysdrop\Internal\Hidden;

/**
 * Runs your courier company's Waysdrop jobs from your own server.
 *
 * ```php
 * $courier = new CourierClient(getenv('WAYSDROP_COURIER_KEY'));
 * $company = $courier->getCourierAccount()['company'];
 * ```
 *
 * Every method has the name of the API's operation, and takes, in this order: the ids in the
 * path, the body or the filters, then options. It gives you the answer's `data`, or throws a
 * `CourierError`. The list methods give a `CourierList`.
 *
 * Your key belongs on your server: never put it in an app or a web page.
 *
 * @phpstan-import-type PageInfo from CourierTypes
 */
final class CourierClient
{
    use CourierOperations;

    private const BASE_URL = 'https://api.waysdrop.com';
    private const STAGING_BASE_URL = 'https://staging-api.waysdrop.com';

    private readonly Transport $transport;

    /** @var 'test'|'live'|'staging' */
    private readonly string $mode;

    /**
     * @param string|false|null $apiKey The key from the courier website, under API (`false` is what
     *   `getenv` gives for an unset variable). It decides everything: `wsc_test_...` works with
     *   practice jobs, `wsc_live_...` with real ones.
     * @param string|null $baseUrl Another address for the API, for example a test server of your
     *   own. Must be `https`, or this computer.
     * @param int|float $timeout How long one try may take, in seconds. Default 30.
     * @param int $maxRetries How many times a call is sent again when that is safe. Default 2; 0 turns it off.
     * @param ClientInterface|null $http Your own Guzzle client, for example one that goes through a proxy.
     * @throws \InvalidArgumentException for a missing or wrong key or setting
     */
    public function __construct(
        #[\SensitiveParameter] string|false|null $apiKey,
        ?string $baseUrl = null,
        int|float $timeout = Transport::DEFAULT_TIMEOUT_SECONDS,
        int $maxRetries = Transport::DEFAULT_RETRIES,
        ?ClientInterface $http = null,
    ) {
        $key = new Hidden((string) $apiKey);
        // So that no error from here on can show it, also before PHP 8.2.
        $apiKey = null;
        $this->mode = self::mode($key);
        // Keys of our staging system start with wsc_staging_ and work only there.
        $home = $this->mode === 'staging' ? self::STAGING_BASE_URL : self::BASE_URL;
        $this->transport = new Transport($key, $baseUrl ?? $home, $timeout, $maxRetries, $http);
    }

    /**
     * The key's kind, or why it is refused, in words that never repeat it.
     *
     * @param Hidden<string> $key
     * @return 'test'|'live'|'staging'
     */
    private static function mode(Hidden $key): string
    {
        if ($key->value() === '') {
            throw new \InvalidArgumentException('apiKey is missing. Make a test key on the courier website, under API, and pass it in: new CourierClient(getenv(\'WAYSDROP_COURIER_KEY\'))');
        }
        if (str_starts_with($key->value(), 'wsp_')) {
            throw new \InvalidArgumentException('This is a merchant key (wsp_). The courier API needs a courier key, which starts with wsc_. Make one on the courier website, under API.');
        }
        // Only its shape: Waysdrop says exactly what is wrong with the rest.
        if (preg_match('/\Awsc_[A-Za-z0-9_]+\z/', $key->value()) !== 1) {
            throw new \InvalidArgumentException('This is not a courier key. It starts with wsc_test_ or wsc_live_ and has no spaces or line breaks. Copy it again.');
        }
        return match (true) {
            str_starts_with($key->value(), 'wsc_staging_') => 'staging',
            str_starts_with($key->value(), 'wsc_live_') => 'live',
            default => 'test',
        };
    }

    /**
     * What `var_dump` and `print_r` show: the settings, never the key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => "[hidden {$this->mode} key]",
            'baseUrl' => $this->transport->baseUrl,
            'timeout' => $this->transport->timeout,
            'maxRetries' => $this->transport->maxRetries,
        ];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A CourierClient holds your key and cannot be serialised. Make a new one where you need it, for example inside the queued job.');
    }

    /**
     * @param array<array-key, mixed> $options
     * @param array<array-key, mixed>|null $query
     * @param array<array-key, mixed>|null $json
     * @param array<array-key, mixed>|null $form
     */
    private function send(
        string $operation,
        string $method,
        string $path,
        array $options,
        ?array $query = null,
        #[\SensitiveParameter] ?array $json = null,
        #[\SensitiveParameter] ?array $form = null,
        bool $keyed = true,
    ): mixed {
        return $this->transport->send($operation, $method, $path, $options, $query, $json, $form, $keyed);
    }

    private function path(string $template, string ...$ids): string
    {
        return Transport::path($template, ...$ids);
    }

    /**
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $options
     * @return CourierList<mixed>
     */
    private function list(string $operation, string $path, array $query, array $options): CourierList
    {
        return new CourierList(function (?string $cursor) use ($operation, $path, $query, $options): array {
            if ($cursor !== null) {
                $query['cursor'] = $cursor;
            }
            $page = $this->transport->send($operation, 'GET', $path, $options, $query);
            if (!is_array($page['items'] ?? null) || !is_array($page['page'] ?? null)) {
                throw new CourierError(CourierError::UNEXPECTED_RESPONSE, 'The answer has no page of items.', 'Check `baseUrl` and any proxy in between.', $operation);
            }
            /** @var array{items: list<mixed>, page: PageInfo} $page */
            return $page;
        });
    }
}
