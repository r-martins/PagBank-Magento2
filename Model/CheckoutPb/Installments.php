<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

/**
 * Installment config options sent to Checkout PB (API cap is 12).
 */
class Installments
{
    public function maxInstallments(bool $limit, int $configuredMax): ?int
    {
        if (!$limit) {
            return null;
        }

        return max(1, min(12, $configuredMax));
    }

    public function interestFree(string $option, int $fixed, int $minTotalReais, float $orderTotalReais): int
    {
        if ($option === '' || $option === 'buyer') {
            return 0;
        }

        if ($option === 'fixed') {
            return max(0, min(12, $fixed));
        }

        $minTotalReais = max(5, $minTotalReais);
        if ($minTotalReais <= 0) {
            return 0;
        }
        $installments = (int) floor($orderTotalReais / $minTotalReais);
        if ($installments === 1) {
            return 0;
        }

        return $installments > 12 ? 12 : max(0, $installments);
    }
}
