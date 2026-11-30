<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

class PayUrl
{
    /**
     * @param list<string> $extraHosts
     */
    public function fromResponse(array $response): string
    {
        $links = $response['links'] ?? [];
        if (is_array($links)) {
            foreach ($links as $link) {
                if (!is_array($link)) {
                    continue;
                }
                $rel = strtoupper((string) ($link['rel'] ?? ''));
                $href = (string) ($link['href'] ?? '');
                if ($rel === 'PAY' && $href !== '') {
                    return $href;
                }
            }
        }

        return (string) ($response['url'] ?? '');
    }

    public function isAllowed(string $url): bool
    {
        if ($url === '' || !preg_match('#^https://#i', $url)) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        foreach (['checkout.pbintegracoes.com', 'checkout.pb.local', 'localhost'] as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }

        return false;
    }
}
