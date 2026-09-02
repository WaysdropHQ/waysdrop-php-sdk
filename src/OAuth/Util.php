<?php

declare(strict_types=1);

namespace Waysdrop\OAuth;

final class OAuthException extends \RuntimeException
{
    public function __construct(
        public readonly int $statusCode,
        public readonly ?string $error = null,
        public readonly ?string $errorDescription = null,
        string $message = 'OAuth request failed',
    ) {
        parent::__construct($errorDescription ?? $message);
    }
}

final class Util
{
    public static function inferIssuer(string $clientId): string
    {
        if (str_starts_with($clientId, 'wdo_staging_')) {
            return 'https://staging-api.waysdrop.com';
        }
        if (str_starts_with($clientId, 'wdo_live_')) {
            return 'https://api.waysdrop.com';
        }
        return 'https://staging-api.waysdrop.com';
    }

    public static function validateClientId(string $clientId): void
    {
        if (!preg_match('/^wdo_(live|staging)_[a-f0-9]{32}$/', $clientId)) {
            throw new \InvalidArgumentException(
                'Invalid OAuth client ID format. Expected wdo_live_… or wdo_staging_… with 32 hex chars.'
            );
        }
    }

    public static function generateCodeVerifier(int $length = 64): string
    {
        $raw = rtrim(strtr(base64_encode(random_bytes($length)), '+/', '-_'), '=');
        return substr(preg_replace('/[^a-zA-Z0-9\-._~]/', '', $raw) ?? '', 0, $length);
    }

    public static function generateCodeChallenge(string $codeVerifier, string $method = 'S256'): string
    {
        if ($method === 'plain') {
            return $codeVerifier;
        }
        return rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    }

    /** @return array{code_verifier:string,code_challenge:string,code_challenge_method:string} */
    public static function generatePkcePair(): array
    {
        $verifier = self::generateCodeVerifier();
        return [
            'code_verifier' => $verifier,
            'code_challenge' => self::generateCodeChallenge($verifier, 'S256'),
            'code_challenge_method' => 'S256',
        ];
    }

    public static function buildAuthorizeUrl(
        string $authorizationEndpoint,
        string $clientId,
        string $redirectUri,
        ?string $scope = null,
        ?string $state = null,
        ?array $pkce = null,
    ): string {
        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $scope ?? 'openid profile email',
        ];
        if ($state !== null) {
            $params['state'] = $state;
        }
        if ($pkce !== null) {
            $params['code_challenge'] = $pkce['code_challenge'];
            $params['code_challenge_method'] = $pkce['code_challenge_method'];
        }
        return $authorizationEndpoint . '?' . http_build_query($params);
    }
}
