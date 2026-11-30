<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Plugin\Checkout;

use Magento\Checkout\Controller\Index\Index;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Controller\Result\RedirectFactory;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\Partner\Capabilities;

class RedirectToCheckoutPb
{
    public function __construct(
        private readonly ConfigCheckoutPb $config,
        private readonly Capabilities $capabilities,
        private readonly CheckoutSession $checkoutSession,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    /**
     * @param mixed $result
     * @return mixed
     */
    public function aroundExecute(Index $subject, callable $proceed)
    {
        // One-shot: after a Start failure, allow Magento checkout once, then retry Checkout PB.
        if ($this->checkoutSession->getData('checkout_pb_fallback')) {
            $this->checkoutSession->unsetData('checkout_pb_fallback');

            return $proceed();
        }
        $quote = $this->checkoutSession->getQuote();
        $storeId = $quote->getStoreId();
        if (!$quote->getItemsCount()) {
            return $proceed();
        }
        if (!$this->capabilities->forStore($storeId)->hasCheckoutPb()) {
            return $proceed();
        }
        if (!$this->config->isDefaultMode($storeId)) {
            return $proceed();
        }

        $redirect = $this->redirectFactory->create();
        $redirect->setPath('pb/checkout/start');

        return $redirect;
    }
}
