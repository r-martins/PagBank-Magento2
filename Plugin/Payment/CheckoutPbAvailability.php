<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Plugin\Payment;

use Magento\Framework\Registry;
use Magento\Payment\Model\Method\Adapter;
use Magento\Quote\Api\Data\CartInterface;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\Partner\Capabilities;

class CheckoutPbAvailability
{
    public function __construct(
        private readonly ConfigCheckoutPb $config,
        private readonly Capabilities $capabilities,
        private readonly Registry $registry
    ) {
    }

    /**
     * @param CartInterface|null $quote
     */
    public function aroundIsAvailable(Adapter $subject, callable $proceed, $quote = null): bool
    {
        if ($subject->getCode() !== ConfigCheckoutPb::METHOD_CODE) {
            return (bool) $proceed($quote);
        }

        $storeId = $quote ? $quote->getStoreId() : null;
        if (!$this->capabilities->forStore($storeId)->hasCheckoutPb()) {
            return false;
        }

        $mode = $this->config->getMode($storeId);
        if ($mode === ConfigCheckoutPb::MODE_PAYMENT_METHOD) {
            return (bool) $proceed($quote);
        }

        // Default mode: hide from Magento payment list, allow only while placing hosted order.
        if ($mode === ConfigCheckoutPb::MODE_DEFAULT
            && $this->registry->registry('rm_pagbank_checkout_pb_place')
        ) {
            return (bool) $proceed($quote);
        }

        return false;
    }
}
