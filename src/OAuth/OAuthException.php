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
