<?php

declare(strict_types=1);

namespace Waysdrop\Courier;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Handler\CurlMultiHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Is;
use Psr\Http\Message\ResponseInterface;
use Waysdrop\Internal\Hidden;

/**
 * Sends calls with the key, and sends them again when that is safe.
 *
 * The key is added to the headers only where the request leaves, and no request object is
 * kept in an error, so it can't show in a stack trace or a log.
 *
 * @internal
 */
final class Transport
{
    public const DEFAULT_TIMEOUT_SECONDS = 30;
    public const DEFAULT_RETRIES = 2;
    /** The longest we wait between two tries. A longer `Retry-After` is yours to plan. */
    private const MAX_WAIT_SECONDS = 60;
    /** The first wait when Waysdrop named none. */
    private const FIRST_WAIT_SECONDS = 0.5;
    /** How often `shouldStop` is asked while waiting. */
    private const STOP_CHECK_SECONDS = 0.1;
    private const CURL_TIMED_OUT = 28;

    /** @var Hidden<string> */
    private readonly Hidden $key;

    /** @var Hidden<ClientInterface> */
    private readonly Hidden $http;

    private readonly bool $ownHttp;

    /** @var array{0: CurlMultiHandler, 1: HttpClient}|null made for the first call with `shouldStop` */
    private ?array $stoppable = null;

    /** @var \Closure(): float from 0 to 1: the random part of a wait */
    private \Closure $random;

    public readonly string $baseUrl;
    public readonly float $timeout;
    public readonly int $maxRetries;

    /** @param Hidden<string> $key already checked */
    public function __construct(Hidden $key, string $baseUrl, int|float $timeout, int $maxRetries, ?ClientInterface $http)
    {
        $this->key = $key;
        $this->baseUrl = self::checkBaseUrl($baseUrl);
        $this->timeout = self::checkTimeout($timeout);
        if ($maxRetries < 0 || $maxRetries > 10) {
            throw new \InvalidArgumentException('maxRetries must be a whole number from 0 to 10');
        }
        $this->maxRetries = $maxRetries;
        $this->ownHttp = $http === null;
        $this->http = new Hidden($http ?? new HttpClient());
        $this->random = static fn (): float => random_int(0, 1_000_000) / 1_000_000;
    }

    /**
     * A path with ids in it. An empty id would reach another route (`/jobs/` is the list), and
     * `..` would climb out of this one, so both are refused here.
     */
    public static function path(string $template, string ...$ids): string
    {
        foreach ($ids as $id) {
            if (preg_match('/\A[A-Za-z0-9_-]+\z/', $id) !== 1) {
                throw new \InvalidArgumentException('The id is missing or is not an id from the courier API. Is it a rider who has not accepted the invitation yet? Then `id` is null.');
            }
        }
        return sprintf($template, ...$ids);
    }

    // ------------------------------------------------------------ settings

    /** The key goes to this address, so it must be encrypted on the way. */
    private static function checkBaseUrl(string $url): string
    {
        // Strict on purpose: no user, password, query, fragment, space or backslash.
        if (preg_match('~\A(https?)://(\[[0-9a-f:.]+\]|[a-z0-9._-]+)(:[0-9]{1,5})?(/[^?#@\\\\\s\x00-\x1f\x7f]*)?\z~i', $url, $m) !== 1) {
            throw new \InvalidArgumentException('baseUrl must be only an address, such as https://api.example.com: no password, ? or #');
        }
        if (strtolower($m[1]) !== 'https' && !in_array(strtolower($m[2]), ['localhost', '127.0.0.1', '[::1]'], true)) {
            throw new \InvalidArgumentException('baseUrl must start with https://');
        }
        return rtrim($url, '/');
    }

    private static function checkTimeout(mixed $seconds): float
    {
        if ((!is_int($seconds) && !is_float($seconds)) || !is_finite($seconds) || $seconds <= 0) {
            throw new \InvalidArgumentException('timeout must be a number of seconds above 0');
        }
        return (float) $seconds;
    }

    // ------------------------------------------------------------- retries

    /**
     * Seconds to wait before the same call is sent again, or null when it must not be. Sent
     * again: no answer, no answer in time, 429, a server that failed or was busy, and our own
     * first try that is still being handled. The idempotency key makes that safe. Never by
     * status alone: `CODE_UNAVAILABLE` needs a new code from the receiver, and the old one
     * would count as a wrong guess.
     *
     * The wait is `Retry-After` (or half a second), doubled for each retry before this one, at
     * most a minute, plus a random part of a second so that servers don't come back together.
     */
    public static function retryWait(CourierError $error, int $retriesDone, float $random): ?float
    {
        $again = $error->statusCode === 429 || match ($error->errorCode) {
            CourierError::CONNECTION_FAILED, CourierError::REQUEST_TIMED_OUT => true,
            'SERVICE_BUSY' => $error->statusCode === 503,
            'INTERNAL_ERROR' => $error->statusCode === 500,
            'IDEMPOTENCY_REQUEST_IN_PROGRESS' => $error->statusCode === 409,
            // With no code of ours, something in front of the API answered.
            CourierError::UNEXPECTED_RESPONSE => in_array($error->statusCode, [500, 502, 503, 504], true),
            default => false,
        };
        $first = $error->retryAfterSeconds ?? self::FIRST_WAIT_SECONDS;
        if (!$again || $first > self::MAX_WAIT_SECONDS) {
            return null;
        }
        return min($first * 2 ** $retriesDone, self::MAX_WAIT_SECONDS) + $random;
    }

    /** @param (callable(): bool)|null $shouldStop */
    private function wait(float $seconds, ?callable $shouldStop, string $operation, ?string $idempotencyKey): void
    {
        $until = hrtime(true) + (int) ($seconds * 1e9);
        for (;;) {
            if ($shouldStop !== null && $shouldStop()) {
                throw new CallStopped($operation, $idempotencyKey);
            }
            $left = ($until - hrtime(true)) / 1e9;
            if ($left <= 0) {
                return;
            }
            // Looped: a signal can end a sleep early.
            usleep((int) ceil(min($left, $shouldStop === null ? $left : self::STOP_CHECK_SECONDS) * 1e6));
        }
    }

    // ------------------------------------------------------------- sending

    /**
     * One call, with its retries. Body and file are made once, so every try sends the same.
     *
     * @param array<array-key, mixed> $options the caller's
     * @param array<array-key, mixed>|null $query
     * @param array<array-key, mixed>|null $json
     * @param array<array-key, mixed>|null $form
     * @return array<array-key, mixed> the answer's `data`
     */
    public function send(
        string $operation,
        string $method,
        string $path,
        array $options,
        ?array $query = null,
        #[\SensitiveParameter] ?array $json = null,
        #[\SensitiveParameter] ?array $form = null,
        bool $keyed = true,
    ): array {
        $keyed = $keyed && $method !== 'GET';
        $allowed = ['timeout', 'correlationId', 'shouldStop', ...($keyed ? ['idempotencyKey'] : [])];
        $unknown = array_diff(array_keys($options), $allowed);
        if ($unknown !== []) {
            // A misspelt `idempotencyKey` must not pass in silence.
            throw new \InvalidArgumentException("{$operation} takes no option " . implode(', ', $unknown) . '. It takes: ' . implode(', ', $allowed));
        }
        $timeout = isset($options['timeout']) ? self::checkTimeout($options['timeout']) : $this->timeout;
        $shouldStop = $options['shouldStop'] ?? null;
        if ($shouldStop !== null && !is_callable($shouldStop)) {
            throw new \InvalidArgumentException('shouldStop must be a function that returns true or false');
        }

        $headers = ['Accept' => 'application/json'];
        $correlationId = $options['correlationId'] ?? null;
        if ($correlationId !== null) {
            if (!is_string($correlationId) || preg_match('/\A[\x21-\x7e]+\z/', $correlationId) !== 1) {
                throw new \InvalidArgumentException('correlationId must be plain text without spaces. A UUID is best.');
            }
            $headers['X-Correlation-Id'] = $correlationId;
        }
        $idempotencyKey = null;
        if ($keyed) {
            $idempotencyKey = $options['idempotencyKey'] ?? self::uuid();
            if (!is_string($idempotencyKey) || preg_match('/\A[A-Za-z0-9_.:-]{1,255}\z/', $idempotencyKey) !== 1) {
                throw new \InvalidArgumentException('idempotencyKey must be 1-255 characters of letters, digits and _ . : -');
            }
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $body = null;
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            try {
                // An empty body is an object, not a list.
                $body = $json === [] ? '{}' : json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } catch (\JsonException) {
                throw new \InvalidArgumentException("The body of {$operation} can't be written as JSON: a text is not UTF-8, or a number is not finite.");
            }
        } elseif ($form !== null) {
            ['body' => $body, 'contentType' => $headers['Content-Type']] = Upload::form($operation, $form);
        }

        $url = "{$this->baseUrl}/api/courier{$path}" . self::queryString($query ?? []);

        for ($retries = 0;; $retries++) {
            try {
                return $this->attempt($operation, $method, $url, $headers, $body, $timeout, $shouldStop, $idempotencyKey);
            } catch (CourierError $error) {
                $wait = $retries < $this->maxRetries ? self::retryWait($error, $retries, ($this->random)()) : null;
                if ($wait === null) {
                    throw $error;
                }
                $this->wait($wait, $shouldStop, $operation, $idempotencyKey);
            }
        }
    }

    /** @param array<array-key, mixed> $query */
    private static function queryString(array $query): string
    {
        $parts = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (!is_scalar($value)) {
                throw new \InvalidArgumentException("The filter {$name} must be a text or a number");
            }
            $text = is_bool($value) ? var_export($value, true) : (string) $value;
            $parts[] = rawurlencode((string) $name) . '=' . rawurlencode($text);
        }
        return $parts === [] ? '' : '?' . implode('&', $parts);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * One try.
     *
     * @param array<string, string> $headers without the key
     * @param (callable(): bool)|null $shouldStop
     * @return array<array-key, mixed>
     */
    private function attempt(
        string $operation,
        string $method,
        string $url,
        array $headers,
        #[\SensitiveParameter] ?string $body,
        float $timeout,
        ?callable $shouldStop,
        ?string $idempotencyKey,
    ): array {
        if ($shouldStop !== null && $shouldStop()) {
            throw new CallStopped($operation, $idempotencyKey);
        }
        $options = [
            'headers' => $headers + ['api-key' => $this->key->value()],
            'timeout' => $timeout,
            'connect_timeout' => $timeout,
            // Followed, a redirect would carry the key to another address.
            'allow_redirects' => false,
            'http_errors' => false,
        ];
        if ($body !== null) {
            $options['body'] = $body;
        }
        if (str_starts_with(strtolower($url), 'http:')) {
            // Only this computer: never through a proxy, which would read the key.
            $options['proxy'] = '';
        }

        try {
            $response = $shouldStop !== null && $this->ownHttp && function_exists('curl_multi_exec')
                ? $this->sendStoppable($method, $url, $options, $shouldStop, $operation, $idempotencyKey)
                : $this->http->value()->request($method, $url, $options);
            $status = $response->getStatusCode();
            $text = (string) $response->getBody();
        } catch (GuzzleException $e) {
            // Nothing of the cause but its number: it holds the request, and the key.
            $errno = method_exists($e, 'getHandlerContext') ? ($e->getHandlerContext()['errno'] ?? null) : null;
            $timedOut = $errno === self::CURL_TIMED_OUT || stripos($e->getMessage(), 'timed out') !== false;
            $cause = is_int($errno) && $errno > 0 ? " (cURL error {$errno})" : '';
            throw self::clientError(
                $timedOut ? CourierError::REQUEST_TIMED_OUT : CourierError::CONNECTION_FAILED,
                $timedOut ? "No answer within {$timeout} seconds." : "Could not reach Waysdrop{$cause}.",
                $operation,
                $idempotencyKey,
            );
        }

        // The answer is read here, not in a function of its own: whatever an error's stack
        // trace holds as an argument can end up in a log, and the answer must not.
        $answer = json_decode($text, true);
        $ok = $status >= 200 && $status < 300;
        if ($ok && is_array($answer) && is_array($answer['data'] ?? null)) {
            return $answer['data'];
        }

        $header = $response->getHeaderLine('X-Correlation-Id');
        $wait = $response->getHeaderLine('Retry-After');
        // Delta-seconds only; an HTTP date is ignored.
        $retryAfter = preg_match('/\A[0-9]{1,6}\z/', $wait) === 1 ? (int) $wait : null;
        $details = is_array($answer) && is_array($answer['details'] ?? null) ? $answer['details'] : null;
        $code = $details['code'] ?? null;

        if ($ok || $details === null || !is_string($code)) {
            // Its text is not repeated: we don't know who wrote it.
            throw self::clientError(
                CourierError::UNEXPECTED_RESPONSE,
                $status >= 300 && $status < 400
                    ? "The answer is a redirect (status {$status}). It is not followed, because your key would go along."
                    : "The answer (status {$status}) is not from the courier API.",
                $operation,
                $idempotencyKey,
                $status,
                $header === '' ? null : $header,
                $retryAfter,
            );
        }

        $textOr = static fn (mixed $value, string $other): string => is_string($value) && $value !== '' ? $value : $other;
        $seconds = $details['retryAfterSeconds'] ?? null;
        throw new CourierError(
            $code,
            $textOr($answer['message'] ?? null, 'This did not work.'),
            $textOr($details['nextStep'] ?? null, "See the error's code in the documentation."),
            $operation,
            $status,
            $details,
            $textOr($answer['correlationId'] ?? null, $header) ?: null,
            $retryAfter ?? (is_int($seconds) || is_float($seconds) ? (int) ceil($seconds) : null),
            $idempotencyKey,
        );
    }

    /**
     * The same request, driven step by step so that `shouldStop` can end it half way.
     *
     * @param array<string, mixed> $options
     * @param callable(): bool $shouldStop
     */
    private function sendStoppable(
        string $method,
        string $url,
        #[\SensitiveParameter] array $options,
        callable $shouldStop,
        string $operation,
        ?string $idempotencyKey,
    ): ResponseInterface {
        if ($this->stoppable === null) {
            $handler = new CurlMultiHandler(['select_timeout' => self::STOP_CHECK_SECONDS / 2]);
            $this->stoppable = [$handler, new HttpClient(['handler' => HandlerStack::create($handler)])];
        }
        [$handler, $client] = $this->stoppable;
        $promise = $client->requestAsync($method, $url, $options);
        while (Is::pending($promise)) {
            if ($shouldStop()) {
                $promise->cancel();
                throw new CallStopped($operation, $idempotencyKey);
            }
            $handler->tick();
        }
        return $promise->wait();
    }

    // -------------------------------------------------------------- answers

    private static function clientError(
        string $code,
        string $message,
        string $operation,
        ?string $idempotencyKey,
        ?int $statusCode = null,
        ?string $correlationId = null,
        ?int $retryAfterSeconds = null,
    ): CourierError {
        $nextStep = match ($code) {
            CourierError::CONNECTION_FAILED => 'Check your network, then make the call again.',
            CourierError::REQUEST_TIMED_OUT => 'Make the call again, or give it a longer `timeout`.',
            default => 'Check `baseUrl` and any proxy in between. If they are right, try again later.',
        };
        if ($idempotencyKey !== null && $code !== CourierError::UNEXPECTED_RESPONSE) {
            $nextStep .= ' The action may have happened: use the same `idempotencyKey` (it is on this error) and nothing happens twice.';
        }
        return new CourierError($code, $message, $nextStep, $operation, $statusCode, [], $correlationId, $retryAfterSeconds, $idempotencyKey);
    }
}
