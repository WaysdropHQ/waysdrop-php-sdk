<?php

declare(strict_types=1);

namespace Waysdrop;

final class Util
{
    // `\A...\z`: `$` would let a last line break through, and Guzzle repeats a bad header in its error.
    private const SECRET_KEY_PATTERN = '/\Awsp_(live|staging)_[a-f0-9]{64}\z/';
    private const PUBLIC_KEY_PATTERN = '/\Awsp_pub_(live|staging)_[a-f0-9]{64}\z/';

    public static function validateApiKey(#[\SensitiveParameter] string $apiKey): void
    {
        if (
            !preg_match(self::SECRET_KEY_PATTERN, $apiKey)
            && !preg_match(self::PUBLIC_KEY_PATTERN, $apiKey)
        ) {
            throw new \InvalidArgumentException(
                'Invalid API key format. Expected wsp_live_/wsp_staging_ or wsp_pub_live_/wsp_pub_staging_ with 64 hex chars.'
            );
        }
    }

    /** @return 'secret'|'public' */
    public static function inferKeyType(#[\SensitiveParameter] string $apiKey): string
    {
        if (preg_match(self::PUBLIC_KEY_PATTERN, $apiKey)) {
            return 'public';
        }
        if (preg_match(self::SECRET_KEY_PATTERN, $apiKey)) {
            return 'secret';
        }
        throw new \InvalidArgumentException('Invalid API key format');
    }

    public static function inferBaseUrl(#[\SensitiveParameter] string $apiKey): string
    {
        if (str_contains($apiKey, '_staging_')) {
            return 'https://staging-api.waysdrop.com';
        }
        if (str_contains($apiKey, '_live_')) {
            return 'https://api.waysdrop.com';
        }
        return 'https://staging-api.waysdrop.com';
    }
}
