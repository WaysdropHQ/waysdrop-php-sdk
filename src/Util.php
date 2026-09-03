<?php

declare(strict_types=1);

namespace Waysdrop;

final class Util
{
    private const SECRET_KEY_PATTERN = '/^wsp_(live|staging)_[a-f0-9]{64}$/';
    private const PUBLIC_KEY_PATTERN = '/^wsp_pub_(live|staging)_[a-f0-9]{64}$/';

    public static function validateApiKey(string $apiKey): void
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
    public static function inferKeyType(string $apiKey): string
    {
        if (preg_match(self::PUBLIC_KEY_PATTERN, $apiKey)) {
            return 'public';
        }
        if (preg_match(self::SECRET_KEY_PATTERN, $apiKey)) {
            return 'secret';
        }
        throw new \InvalidArgumentException('Invalid API key format');
    }

    public static function inferBaseUrl(string $apiKey): string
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
