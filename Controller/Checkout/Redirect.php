<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use RicardoMartins\PagBank\Model\CheckoutPb\PayUrl;

class Redirect implements HttpGetActionInterface
{
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly PayUrl $payUrl,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager
    ) {
    }

    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $order = $this->checkoutSession->getLastRealOrder();
        $url = '';
        if ($order && $order->getPayment()) {
            $url = (string) $order->getPayment()->getAdditionalInformation('checkout_pb_pay_url');
        }
        if (!$this->payUrl->isAllowed($url)) {
            $this->messageManager->addErrorMessage(__('Checkout PB did not return a payment URL.'));

            return $redirect->setPath('checkout/cart');
        }

        return $redirect->setUrl($url);
    }
}
