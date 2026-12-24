<?php

declare(strict_types=1);

namespace Waysdrop\OAuth;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Waysdrop\Internal\Hidden;
use Waysdrop\Internal\HttpSafety;

final class Client
{
    private const TIMEOUT_SECONDS = 30;

    /** @var Hidden<HttpClient> */
    private Hidden $http;
    /** @var Hidden<string>|null */
    private ?Hidden $clientSecret;
    private ?array $discovery = null;

    public function __construct(
        private readonly string $clientId,
        private readonly string $redirectUri,
        #[\SensitiveParameter] ?string $clientSecret = null,
        private readonly ?string $issuer = null,
        ?HttpClient $http = null,
    ) {
        $this->clientSecret = $clientSecret === null ? null : new Hidden($clientSecret);
        // So that no error from here on can show it, also before PHP 8.2.
        $clientSecret = null;
        $secret = $this->clientSecret?->value() ?? '';
        if ($secret !== '' && !self::isPlain($secret)) {
            throw new \InvalidArgumentException('clientSecret has a space, line break or other character that can\'t be in it. Copy it again.');
        }
        Util::validateClientId($this->clientId);
        $base = HttpSafety::baseUrl($this->issuer ?? Util::inferIssuer($this->clientId), 'issuer');
        $this->http = new Hidden($http ?? new HttpClient(['base_uri' => $base, 'timeout' => self::TIMEOUT_SECONDS]));
    }

    /**
     * What `var_dump` and `print_r` show: never the client secret.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'clientId' => $this->clientId,
            'redirectUri' => $this->redirectUri,
            'issuer' => $this->issuer,
            'clientSecret' => $this->clientSecret === null ? null : '[hidden]',
        ];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A Waysdrop OAuth client holds your client secret and cannot be serialised. Make a new one where you need it.');
    }

    /** @return array<string,mixed> */
    public function getDiscovery(): array
    {
        return $this->discovery ??= $this->request('GET', '/oauth/.well-known/openid-configuration');
    }

    public function buildAuthorizeUrl(
        ?string $scope = null,
        ?string $state = null,
        ?array $pkce = null,
    ): string {
        $issuer = rtrim($this->issuer ?? Util::inferIssuer($this->clientId), '/');
        return Util::buildAuthorizeUrl(
            $issuer . '/oauth/authorize',
            $this->clientId,
            $this->redirectUri,
            $scope,
            $state,
            $pkce,
        );
    }

    /** @return array<string,mixed> */
    public function exchangeCode(#[\SensitiveParameter] string $code, #[\SensitiveParameter] ?string $codeVerifier = null): array
    {
        $body = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
            'client_id' => $this->clientId,
        ];
        if ($codeVerifier !== null) {
            $body['code_verifier'] = $codeVerifier;
        }
        return $this->request('POST', '/oauth/token', $body, signed: true);
    }

    /** @return array<string,mixed> */
    public function refreshToken(#[\SensitiveParameter] string $refreshToken): array
    {
        $body = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->clientId,
        ];
        return $this->request('POST', '/oauth/token', $body, signed: true);
    }

    public function revokeToken(#[\SensitiveParameter] string $token): void
    {
        $body = [
            'token' => $token,
            'client_id' => $this->clientId,
        ];
        // A revocation may answer with nothing at all (RFC 7009).
        $this->request('POST', '/oauth/revoke', $body, signed: true, emptyIsOk: true);
    }

    /** @return array<string,mixed> */
    public function getUserInfo(#[\SensitiveParameter] string $accessToken): array
    {
        // Guzzle repeats a header it cannot send in its error, so check here and repeat nothing.
        if (!self::isPlain($accessToken)) {
            throw new \InvalidArgumentException('accessToken is empty, or has a space, line break or other character that can\'t be in it.');
        }
        return $this->request('GET', '/oauth/userinfo', null, [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);
    }

    private static function isPlain(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[\x21-\x7E]+\z/', $value) === 1;
    }

    /**
     * @param array<string,string>|null $body
     * @param array<string,string> $headers
     * @param bool $signed add the client secret here, so that it is no argument a stack trace could show
     * @return array<string,mixed>
     */
    private function request(
        string $method,
        string $path,
        #[\SensitiveParameter] ?array $body = null,
        #[\SensitiveParameter] array $headers = [],
        bool $signed = false,
        bool $emptyIsOk = false,
    ): array {
        $http = $this->http->value();
        // Followed, a redirect would carry the secret or token to another address.
        $options = ['headers' => array_merge(['Accept' => 'application/json'], $headers), 'allow_redirects' => false];
        if ($body !== null) {
            if ($signed && $this->clientSecret !== null) {
                $body['client_secret'] = $this->clientSecret->value();
            }
            $options['json'] = $body;
        }
        // A client of your own with no time limit: no call may wait for ever.
        $options += HttpSafety::timeLimit($http, self::TIMEOUT_SECONDS);
        try {
            $res = $http->request($method, $path, $options);
        } catch (BadResponseException $e) {
            throw self::refusal($e->getResponse());
        } catch (GuzzleException $e) {
            throw new OAuthException(500, message: $e->getMessage());
        }
        $status = $res->getStatusCode();
        // A client of your own can have `http_errors` off: a refusal is still an error.
        if ($status >= 400) {
            throw self::refusal($res);
        }
        if ($status >= 300) {
            throw new OAuthException($status, message: "The answer is a redirect (status {$status}). It is not followed, because your credentials would go along.");
        }
        $text = (string) $res->getBody();
        if ($text === '' && $emptyIsOk) {
            return [];
        }
        $data = json_decode($text, true);
        if (!is_array($data)) {
            throw self::refusal($res);
        }
        /** @var array<string,mixed> $data */
        return $data;
    }

    /** The error an answer stands for. A text that is not ours is never repeated. */
    private static function refusal(#[\SensitiveParameter] ResponseInterface $response): OAuthException
    {
        $status = $response->getStatusCode();
        $payload = json_decode((string) $response->getBody(), true);
        if (!is_array($payload)) {
            return new OAuthException($status, message: "The answer (status {$status}) is not from the Waysdrop API.");
        }
        return new OAuthException(
            $status,
            is_string($payload['error'] ?? null) ? $payload['error'] : null,
            is_string($payload['error_description'] ?? null) ? $payload['error_description'] : null,
        );
    }
}
