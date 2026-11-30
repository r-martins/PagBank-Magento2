<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

/**
 * Checkout PB discount: "5%" or "5.00" (reais), same rules as WooCommerce.
 */
class Discount
{
    public function amount(string $configValue, float $subtotal, float $shipping, bool $excludesShipping): float
    {
        $configValue = trim(str_replace(',', '.', $configValue));
        if ($configValue === '' || $configValue === '0') {
            return 0.0;
        }

        $base = $excludesShipping ? $subtotal : $subtotal + $shipping;
        $base = max(0.0, $base);
        if ($base <= 0) {
            return 0.0;
        }

        if (str_contains($configValue, '%')) {
            $percent = (float) str_replace('%', '', $configValue);
            if ($percent <= 0) {
                return 0.0;
            }

            return round($base * ($percent / 100), 2);
        }

        if (!is_numeric($configValue)) {
            return 0.0;
        }

        $fixed = (float) $configValue;
        if ($fixed <= 0) {
            return 0.0;
        }

        return round(min($fixed, $base), 2);
    }

    public function toCents(float $amount): int
    {
        return max(0, (int) round($amount * 100));
    }
}
