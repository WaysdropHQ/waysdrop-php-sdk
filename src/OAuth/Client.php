<?php

declare(strict_types=1);

namespace Waysdrop\OAuth;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;

final class Client
{
    private HttpClient $http;
    private ?array $discovery = null;

    public function __construct(
        private readonly string $clientId,
        private readonly string $redirectUri,
        private readonly ?string $clientSecret = null,
        private readonly ?string $issuer = null,
        ?HttpClient $http = null,
    ) {
        Util::validateClientId($this->clientId);
        $base = rtrim($this->issuer ?? Util::inferIssuer($this->clientId), '/');
        $this->http = $http ?? new HttpClient(['base_uri' => $base, 'timeout' => 30]);
    }

    /** @return array<string,mixed> */
    public function getDiscovery(): array
    {
        if ($this->discovery !== null) {
            return $this->discovery;
        }
        $res = $this->http->get('/oauth/.well-known/openid-configuration');
        /** @var array<string,mixed> */
        $this->discovery = json_decode((string) $res->getBody(), true, 512, JSON_THROW_ON_ERROR);
        return $this->discovery;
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
    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        $body = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
            'client_id' => $this->clientId,
        ];
        if ($this->clientSecret !== null) {
            $body['client_secret'] = $this->clientSecret;
        }
        if ($codeVerifier !== null) {
            $body['code_verifier'] = $codeVerifier;
        }
        return $this->request('POST', '/oauth/token', $body);
    }

    /** @return array<string,mixed> */
    public function refreshToken(string $refreshToken): array
    {
        $body = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->clientId,
        ];
        if ($this->clientSecret !== null) {
            $body['client_secret'] = $this->clientSecret;
        }
        return $this->request('POST', '/oauth/token', $body);
    }

    public function revokeToken(string $token): void
    {
        $body = [
            'token' => $token,
            'client_id' => $this->clientId,
        ];
        if ($this->clientSecret !== null) {
            $body['client_secret'] = $this->clientSecret;
        }
        $this->request('POST', '/oauth/revoke', $body);
    }

    /** @return array<string,mixed> */
    public function getUserInfo(string $accessToken): array
    {
        return $this->request('GET', '/oauth/userinfo', null, [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);
    }

    /** @param array<string,string>|null $body */
    /** @param array<string,string> $headers */
    /** @return array<string,mixed> */
    private function request(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        try {
            $options = ['headers' => array_merge(['Accept' => 'application/json'], $headers)];
            if ($body !== null) {
                $options['json'] = $body;
            }
            $res = $this->http->request($method, $path, $options);
            /** @var array<string,mixed> */
            return json_decode((string) $res->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (ClientException $e) {
            $response = $e->getResponse();
            $status = $response?->getStatusCode() ?? 500;
            /** @var array<string,mixed> $payload */
            $payload = json_decode((string) ($response?->getBody() ?? ''), true) ?: [];
            throw new OAuthException(
                $status,
                isset($payload['error']) ? (string) $payload['error'] : null,
                isset($payload['error_description']) ? (string) $payload['error_description'] : null,
            );
        } catch (GuzzleException $e) {
            throw new OAuthException(500, message: $e->getMessage());
        }
    }
}
