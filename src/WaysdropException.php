<?php

declare(strict_types=1);

namespace Waysdrop;

final class WaysdropException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?array $details = null,
        public readonly ?array $quota = null,
        public readonly ?string $path = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    /** The API's machine-readable code from details.code (e.g. PACKAGE_SIZE_REMOVED), or null. */
    public function apiCode(): ?string
    {
        $code = $this->details['code'] ?? null;
        return is_string($code) ? $code : null;
    }
}
