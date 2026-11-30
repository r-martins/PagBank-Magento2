<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\CheckoutPb\PayUrl;
use RicardoMartins\PagBank\Model\CheckoutPb\QuotePlacer;
use RicardoMartins\PagBank\Model\Partner\Capabilities;

class Start implements HttpGetActionInterface
{
    public function __construct(
        private readonly ConfigCheckoutPb $config,
        private readonly Capabilities $capabilities,
        private readonly CheckoutSession $checkoutSession,
        private readonly QuotePlacer $quotePlacer,
        private readonly PayUrl $payUrl,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager
    ) {
    }

    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $quote = $this->checkoutSession->getQuote();
        $storeId = $quote->getStoreId();

        if (!$quote->getItemsCount()) {
            $this->messageManager->addNoticeMessage(__('Your cart is empty.'));

            return $redirect->setPath('checkout/cart');
        }
        if (!$this->capabilities->forStore($storeId)->hasCheckoutPb() || !$this->config->isDefaultMode($storeId)) {
            return $redirect->setPath('checkout');
        }

        try {
            $order = $this->quotePlacer->placeFromCart(ConfigCheckoutPb::FLOW_DEFAULT);
            $url = (string) $order->getPayment()->getAdditionalInformation('checkout_pb_pay_url');
            if (!$this->payUrl->isAllowed($url)) {
                throw new LocalizedException(__('Checkout PB did not return a payment URL.'));
            }
            $this->checkoutSession->unsetData('checkout_pb_fallback');

            return $redirect->setUrl($url);
        } catch (\Exception $e) {
            $this->checkoutSession->setData('checkout_pb_fallback', 1);
            $this->messageManager->addNoticeMessage(
                __(
                    'Could not open %1 (%2). Continue the order in the store checkout.',
                    $this->config->getTitle($storeId),
                    $e->getMessage()
                )
            );

            return $redirect->setPath('checkout');
        }
    }
}
