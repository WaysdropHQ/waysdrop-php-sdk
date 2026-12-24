<?php

declare(strict_types=1);

namespace Waysdrop\Courier;

/**
 * Your `shouldStop` returned true, so the call was given up. This is not a `CourierError`:
 * nothing failed. A write may still have happened: send it again with `$idempotencyKey`
 * and nothing happens twice.
 */
final class CallStopped extends \RuntimeException
{
    public function __construct(
        public readonly string $operation,
        public readonly ?string $idempotencyKey = null,
    ) {
        parent::__construct("{$operation} was stopped by shouldStop.");
    }
}
