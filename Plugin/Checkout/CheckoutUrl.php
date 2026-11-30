<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Plugin\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\UrlInterface;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\Partner\Capabilities;

class CheckoutUrl
{
    public function __construct(
        private readonly ConfigCheckoutPb $config,
        private readonly Capabilities $capabilities,
        private readonly CheckoutSession $checkoutSession,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    public function afterGetCheckoutUrl(object $subject, string $result): string
    {
        return $this->resolve($result);
    }

    /**
     * Shared by DefaultConfigProvider and minicart Sidebar (both expose checkoutUrl).
     */
    public function afterGetConfig(object $subject, array $result): array
    {
        if (isset($result['checkoutUrl']) && is_string($result['checkoutUrl'])) {
            $result['checkoutUrl'] = $this->resolve($result['checkoutUrl']);
        }

        return $result;
    }

    private function resolve(string $fallback): string
    {
        try {
            $quote = $this->checkoutSession->getQuote();
        } catch (\Throwable $e) {
            return $fallback;
        }

        $storeId = $quote->getStoreId();
        if (!$quote->getItemsCount()) {
            return $fallback;
        }
        if (!$this->capabilities->forStore($storeId)->hasCheckoutPb()) {
            return $fallback;
        }
        if (!$this->config->isDefaultMode($storeId)) {
            return $fallback;
        }

        return $this->urlBuilder->getUrl('pb/checkout/start');
    }
}
