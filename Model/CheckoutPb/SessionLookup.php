<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

use Laminas\Http\Request;
use Magento\Payment\Gateway\Http\TransferBuilder;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Http\Client\GeneralClient;

/**
 * GET /v1/checkouts/{id} to discover the order created after payment and shipping snapshot.
 */
class SessionLookup
{
    public function __construct(
        private readonly TransferBuilder $transferBuilder,
        private readonly GeneralClient $client,
        private readonly Config $config
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $checkoutId, $storeId = null): ?array
    {
        if (!str_starts_with($checkoutId, 'chk_')) {
            return null;
        }
        try {
            $transfer = $this->transferBuilder
                ->setMethod(Request::METHOD_GET)
                ->setHeaders($this->config->getHeaders($storeId))
                ->setUri($this->config->getApiV1BaseUrl() . 'checkouts/' . rawurlencode($checkoutId))
                ->build();
            $response = $this->client->placeRequest($transfer);
        } catch (\Exception) {
            return null;
        }

        return is_array($response) ? $response : null;
    }

    public function firstOrderId(string $checkoutId, $storeId = null): ?string
    {
        $response = $this->get($checkoutId, $storeId);
        if ($response === null) {
            return null;
        }

        return $this->orderIdFromResponse($response);
    }

    /**
     * @param array<string, mixed> $response
     */
    public function orderIdFromResponse(array $response): ?string
    {
        $ids = $response['order_ids'] ?? [];
        if (is_array($ids) && $ids !== []) {
            $first = (string) $ids[0];
            if ($first !== '' && !str_starts_with($first, 'chk_')) {
                return $first;
            }
        }
        $lastId = (string) ($response['last_result']['order']['id'] ?? '');
        if ($lastId !== '' && !str_starts_with($lastId, 'chk_')) {
            return $lastId;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $response
     */
    public function isExpiredOrInactive(array $response): bool
    {
        $status = strtoupper((string) ($response['status'] ?? ''));
        if (in_array($status, ['EXPIRED', 'INACTIVE', 'CANCELED', 'CANCELLED'], true)) {
            return true;
        }
        $expiresAt = (string) ($response['expires_at'] ?? ($response['expiration_date'] ?? ''));
        if ($expiresAt === '') {
            return false;
        }
        try {
            $exp = new \DateTimeImmutable($expiresAt);
        } catch (\Exception) {
            return false;
        }

        return $exp < new \DateTimeImmutable('now');
    }
}
