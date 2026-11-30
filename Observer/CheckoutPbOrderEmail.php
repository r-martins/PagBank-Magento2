<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\CheckoutPb\PlaceholderCustomer;

class CheckoutPbOrderEmail implements ObserverInterface
{
    public function __construct(private readonly ConfigCheckoutPb $config)
    {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        $quote = $observer->getEvent()->getQuote();
        if (!$order instanceof Order || !$quote instanceof Quote) {
            return;
        }
        if ($quote->getPayment()->getMethod() !== ConfigCheckoutPb::METHOD_CODE) {
            return;
        }

        $payment = $quote->getPayment();
        $isPlaceholder = (int) $payment->getAdditionalInformation('checkout_pb_placeholder_customer') === 1
            || PlaceholderCustomer::isPlaceholderEmail((string) $order->getCustomerEmail());

        if ($isPlaceholder || !$this->config->sendNewOrderEmail($order->getStoreId())) {
            $order->setCanSendNewEmailFlag(false);
        }
    }
}
