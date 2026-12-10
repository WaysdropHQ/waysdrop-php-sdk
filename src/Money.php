<?php

declare(strict_types=1);

namespace Waysdrop;

/**
 * Money on the multi-stop routes travels as integer minor units in a decimal string
 * (`['amountMinor' => '250000', 'currency' => 'NGN']` is NGN 2,500.00), so no amount ever
 * passes through a float. PHP ints overflow past 2^63, so parsing returns the validated
 * digit string, not an int.
 */
final class Money
{
    /** @param array{amountMinor: string, currency: string} $m */
    public static function parseMinorUnits(array $m): string
    {
        $amount = $m['amountMinor'] ?? null;
        if (!is_string($amount) || preg_match('/^-?(0|[1-9][0-9]*)$/D', $amount) !== 1) {
            throw new \InvalidArgumentException(
                'amountMinor must be an integer string, got ' . var_export($amount, true)
            );
        }
        return $amount;
    }

    /**
     * A MoneyInput from integer minor units: 0, or up to 18 digits without a leading zero
     * (so negative, fractional and 10^18-and-over amounts are refused), and a currency of
     * three upper-case letters.
     *
     * @return array{amountMinor: string, currency: string}
     */
    public static function minorUnits(int|string $amount, string $currency): array
    {
        $text = (string) $amount;
        if (preg_match('/^(0|[1-9][0-9]{0,17})$/D', $text) !== 1) {
            throw new \InvalidArgumentException('amount must be 0 or a positive integer of at most 18 digits');
        }
        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            throw new \InvalidArgumentException('currency must be an ISO 4217 code such as NGN');
        }
        return ['amountMinor' => $text, 'currency' => $currency];
    }
}
