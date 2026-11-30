<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Carrier;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Registry;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Magento\Shipping\Model\Rate\Result;
use Magento\Shipping\Model\Rate\ResultFactory;

/**
 * Hidden carrier used only while creating an order for Checkout PB default / one-click.
 */
class CheckoutPb extends AbstractCarrier implements CarrierInterface
{
    protected $_code = 'rmpagbank_checkoutpb';

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        \Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory $rateErrorFactory,
        \Psr\Log\LoggerInterface $logger,
        private readonly ResultFactory $rateResultFactory,
        private readonly MethodFactory $rateMethodFactory,
        private readonly Registry $registry,
        array $data = []
    ) {
        parent::__construct($scopeConfig, $rateErrorFactory, $logger, $data);
    }

    public function collectRates(RateRequest $request)
    {
        if (!$this->isActive()) {
            return false;
        }
        $amount = (float) $this->registry->registry('rm_pagbank_checkout_pb_ship_amount');
        $method = $this->rateMethodFactory->create();
        $method->setCarrier($this->_code);
        $method->setCarrierTitle('Checkout PB');
        $method->setMethod('hosted');
        $method->setMethodTitle((string) __('Checkout PB shipping'));
        $method->setPrice($amount);
        $method->setCost($amount);

        /** @var Result $result */
        $result = $this->rateResultFactory->create();
        $result->append($method);

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public function getAllowedMethods(): array
    {
        return ['hosted' => (string) __('Checkout PB shipping')];
    }

    public function isActive(): bool
    {
        return (bool) $this->registry->registry('rm_pagbank_checkout_pb_place');
    }
}
