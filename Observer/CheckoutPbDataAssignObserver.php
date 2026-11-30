<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Observer;

use Magento\Framework\Event\Observer;
use Magento\Payment\Observer\AbstractDataAssignObserver;
use Magento\Quote\Api\Data\PaymentInterface;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;

class CheckoutPbDataAssignObserver extends AbstractDataAssignObserver
{
    public function __construct(private readonly Config $config)
    {
    }

    public function execute(Observer $observer)
    {
        $data = $this->readDataArgument($observer);
        $additionalData = $data->getData(PaymentInterface::KEY_ADDITIONAL_DATA);
        if (!is_array($additionalData)) {
            $additionalData = [];
        }

        $paymentInfo = $this->readPaymentModelArgument($observer);
        $flow = (string) ($additionalData['checkout_pb_flow'] ?? ConfigCheckoutPb::FLOW_PAYMENT_METHOD);
        if (!in_array($flow, [
            ConfigCheckoutPb::FLOW_DEFAULT,
            ConfigCheckoutPb::FLOW_ONE_CLICK,
            ConfigCheckoutPb::FLOW_PAYMENT_METHOD,
        ], true)) {
            $flow = ConfigCheckoutPb::FLOW_PAYMENT_METHOD;
        }
        $paymentInfo->setAdditionalInformation('checkout_pb_flow', $flow);

        $storeId = $paymentInfo->getOrder() ? $paymentInfo->getOrder()->getStoreId() : null;
        $detector = $this->config->getPartnerDetector($storeId);
        $paymentInfo->setAdditionalInformation('partner', $detector->getPartner());
        $paymentInfo->setAdditionalInformation('connect_key_fp', $detector->fingerprint());
    }
}
