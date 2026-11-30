<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Quote\Total;

use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Address\Total\AbstractTotal;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\CheckoutPb\Discount;

class CheckoutPbDiscount extends AbstractTotal
{
    public function __construct(
        private readonly ConfigCheckoutPb $config,
        private readonly Discount $discount
    ) {
        $this->setCode('checkout_pb_discount');
    }

    public function collect(
        Quote $quote,
        ShippingAssignmentInterface $shippingAssignment,
        Total $total
    ) {
        parent::collect($quote, $shippingAssignment, $total);
        if (!$shippingAssignment->getItems()) {
            return $this;
        }
        if ($quote->getPayment()->getMethod() !== ConfigCheckoutPb::METHOD_CODE) {
            return $this;
        }

        $amount = $this->discount->amount(
            $this->config->getDiscountConfig($quote->getStoreId()),
            (float) $total->getSubtotal(),
            (float) $total->getShippingAmount(),
            $this->config->discountExcludesShipping($quote->getStoreId())
        );
        if ($amount <= 0) {
            return $this;
        }

        $total->addTotalAmount($this->getCode(), -$amount);
        $total->addBaseTotalAmount($this->getCode(), -$amount);

        return $this;
    }

    public function fetch(Quote $quote, Total $total): array
    {
        $amount = (float) $total->getTotalAmount($this->getCode());
        if ($amount === 0.0) {
            return [];
        }

        return [
            'code' => $this->getCode(),
            'title' => __('Checkout PB discount'),
            'value' => $amount,
        ];
    }
}
