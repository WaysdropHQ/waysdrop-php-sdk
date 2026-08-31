<?php

declare(strict_types=1);

namespace Waysdrop;

final class Util
{
    private const API_KEY_PATTERN = '/^wsp_(live|staging)_[a-f0-9]{64}$/';

    public static function validateApiKey(string $apiKey): void
    {
        if (!preg_match(self::API_KEY_PATTERN, $apiKey)) {
            throw new \InvalidArgumentException(
                'Invalid API key format. Expected wsp_live_… or wsp_staging_… with 64 hex chars.'
            );
        }
    }

    public static function inferBaseUrl(string $apiKey): string
    {
        if (str_starts_with($apiKey, 'wsp_staging_')) {
            return 'https://staging-api.waysdrop.com';
        }
        if (str_starts_with($apiKey, 'wsp_live_')) {
            return 'https://api.waysdrop.com';
        }
        return 'https://staging-api.waysdrop.com';
    }
}
