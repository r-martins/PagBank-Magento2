<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

/**
 * Fake Magento customer used until Checkout PB collects the real shopper.
 */
class PlaceholderCustomer
{
    public const EMAIL_DOMAIN = 'pbintegracoes.xyz';

    public static function email(int $quoteId): string
    {
        return 'comprador.' . $quoteId . '.' . time() . '@' . self::EMAIL_DOMAIN;
    }

    public static function isPlaceholderEmail(?string $email): bool
    {
        $email = strtolower(trim((string) $email));
        if ($email === '') {
            return true;
        }

        return str_ends_with($email, '@' . self::EMAIL_DOMAIN)
            || str_ends_with($email, '@example.com');
    }
}
