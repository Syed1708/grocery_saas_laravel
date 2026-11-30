<?php

namespace App\Helpers;

/**
 * Single source of truth for payment methods (parity with grocery-pos-saas lib/payment-methods.ts).
 *
 * Every payment form, filter, ledger posting and validation rule must use these values.
 * Never hardcode an `in:cash,bank,...` list in a controller or a Blade select.
 */
class PaymentMethods
{
    /**
     * @var array<int, string>
     */
    public const METHODS = ['cash', 'bank', 'bkash', 'nagad', 'rocket'];

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            'cash' => 'Cash (নগদ)',
            'bank' => 'Bank (ব্যাংক)',
            'bkash' => 'bKash (বিকাশ)',
            'nagad' => 'Nagad (নগদ)',
            'rocket' => 'Rocket (রকেট)',
        ];
    }

    public static function isValid(?string $method): bool
    {
        return is_string($method) && in_array($method, self::METHODS, true);
    }

    /**
     * Validation rule fragment for a payment method field.
     */
    public static function rule(): string
    {
        return 'in:'.implode(',', self::METHODS);
    }

    /**
     * Map a payment method to the accounts.type value that funds it.
     */
    public static function accountTypeFor(string $method): string
    {
        $normalised = self::normalize($method);

        return $normalised;
    }

    /**
     * Unknown values fall back to cash, mirroring the reference implementation.
     */
    public static function normalize(?string $method): string
    {
        $value = strtolower(trim((string) $method));

        return self::isValid($value) ? $value : 'cash';
    }

    public static function label(?string $method): string
    {
        $options = self::options();

        return $options[strtolower(trim((string) $method))] ?? '—';
    }
}
